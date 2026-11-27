<?php

namespace App\Jobs;

use App\Generations\GenerationStateMachine;
use App\Models\WebhookEvent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessWebhookEvent implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(public int $eventId) {}

    public function handle(GenerationStateMachine $stateMachine): void
    {
        $event = WebhookEvent::find($this->eventId);

        if (! $event || $event->processed_at) {
            return;
        }

        if ($event->type === 'ping') {
            $event->processed_at = now();
            $event->save();

            return;
        }

        $remote = $event->payload['data']['object'] ?? null;

        if ($remote) {
            $stateMachine->apply($remote);
        }

        $event->processed_at = now();
        $event->save();
    }
}
