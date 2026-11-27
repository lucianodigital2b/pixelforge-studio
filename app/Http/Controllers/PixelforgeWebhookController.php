<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessWebhookEvent;
use App\Models\WebhookEvent;
use App\Pixelforge\WebhookSignature;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Receives Pixelforge webhooks. It only verifies, deduplicates and queues:
 * the state change happens in ProcessWebhookEvent, so we always answer fast.
 */
class PixelforgeWebhookController extends Controller
{
    public function __invoke(Request $request): Response
    {
        // Verify against the raw body, before any JSON decoding.
        $payload = $request->getContent();
        $secret = (string) config('services.pixelforge.webhook_secret');

        if ($secret === '' || ! WebhookSignature::verify(
            (string) $request->header('Pixelforge-Signature'),
            $payload,
            $secret,
            time(),
        )) {
            abort(400, 'Invalid Pixelforge signature.');
        }

        $event = json_decode($payload, true);

        if (! is_array($event) || ! isset($event['id'], $event['type'])) {
            abort(400, 'Malformed event.');
        }

        if ($event['type'] === 'ping') {
            return response()->noContent();
        }

        // The unique index on event_id makes this race-safe: when the same event is
        // delivered twice (even concurrently) only one insert wins.
        $inserted = WebhookEvent::query()->insertOrIgnore([
            'event_id' => $event['id'],
            'type' => $event['type'],
            'pixelforge_generation_id' => data_get($event, 'data.object.id'),
            'payload' => $payload,
            'delivery_attempt' => (int) $request->header('Pixelforge-Delivery-Attempt', '1'),
            'received_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($inserted === 1) {
            ProcessWebhookEvent::dispatch(
                WebhookEvent::where('event_id', $event['id'])->value('id'),
            );
        }

        return response()->noContent();
    }
}
