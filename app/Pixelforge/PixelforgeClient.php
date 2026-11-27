<?php

namespace App\Pixelforge;

use App\Models\Generation;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class PixelforgeClient
{
    public function createGeneration(Generation $generation): array
    {
        $payload = [
            'prompt' => $generation->prompt,
            'size' => $generation->size,
            'quality' => $generation->quality,
            'metadata' => [
                'generation_uuid' => $generation->uuid,
                'user_id' => (string) $generation->user_id,
            ],
        ];

        if (! empty($generation->reference_images)) {
            $payload['reference_images'] = $generation->reference_images;
        }

        try {
            $response = $this->client()
                ->withHeaders(['Idempotency-Key' => $generation->uuid])
                ->post('generations', $payload);
        } catch (ConnectionException $e) {
            throw PixelforgeException::connectionFailed($e->getMessage());
        }

        $this->throwIfUnsuccessful($response);

        return $response->json();
    }

    public function getGeneration(string $pixelforgeId): array
    {
        try {
            $response = $this->client()->get('generations/'.$pixelforgeId);
        } catch (ConnectionException $e) {
            throw PixelforgeException::connectionFailed($e->getMessage());
        }

        $this->throwIfUnsuccessful($response);

        return $response->json();
    }

    public function usage(string $start, string $end): array
    {
        try {
            $response = $this->client()->get('usage', [
                'start_date' => $start,
                'end_date' => $end,
            ]);
        } catch (ConnectionException $e) {
            throw PixelforgeException::connectionFailed($e->getMessage());
        }

        $this->throwIfUnsuccessful($response);

        return $response->json();
    }

    private function client()
    {
        return Http::baseUrl(rtrim(config('services.pixelforge.base_url'), '/').'/')
            ->withToken(config('services.pixelforge.key'))
            ->acceptJson()
            ->timeout(15);
    }

    private function throwIfUnsuccessful($response): void
    {
        if ($response->successful()) {
            return;
        }

        $body = $response->json();
        $error = $body['error'] ?? [];
        $retryAfter = $response->header('Retry-After');

        throw new PixelforgeException(
            status: $response->status(),
            errorCode: $error['code'] ?? null,
            errorType: $error['type'] ?? null,
            message: $error['message'] ?? $response->body(),
            retryAfter: $retryAfter !== null ? (int) $retryAfter : null,
        );
    }
}
