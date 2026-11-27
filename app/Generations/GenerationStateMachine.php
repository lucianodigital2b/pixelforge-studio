<?php

namespace App\Generations;

use App\Billing\Wallet;
use App\Jobs\StoreGenerationImage;
use App\Models\Generation;
use App\Pricing\PriceCalculator;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class GenerationStateMachine
{
    private const STATUS_RANK = [
        'pending' => 0,
        'queued' => 1,
        'processing' => 2,
        'succeeded' => 3,
        'failed' => 3,
    ];

    public function apply(array $remote): ?Generation
    {
        $remoteId = $remote['id'] ?? null;
        $generationUuid = $remote['metadata']['generation_uuid'] ?? null;

        $generation = Generation::query()
            ->where('pixelforge_id', $remoteId)
            ->when($generationUuid, fn ($query) => $query->orWhere('uuid', $generationUuid))
            ->first();

        if (! $generation) {
            Log::warning('Pixelforge event for unknown local generation.', [
                'remote_id' => $remoteId,
                'generation_uuid' => $generationUuid,
            ]);

            return null;
        }

        return DB::transaction(function () use ($generation, $remote) {
            $generation = Generation::whereKey($generation->id)->lockForUpdate()->firstOrFail();

            // A generation we failed locally before Pixelforge ever acknowledged it
            // (e.g. the create request timed out and we gave up) may still have been
            // accepted. If Pixelforge reports on it, Pixelforge is the source of truth.
            $failedBeforeAcceptance = $generation->status === 'failed' && $generation->pixelforge_id === null;

            $generation->pixelforge_id = $remote['id'] ?? $generation->pixelforge_id;

            // Pixelforge bills at the rates fixed when it created the generation, so
            // those (not the pricing we estimated with) are what we charge from.
            if (isset($remote['rates'])) {
                $this->fillRates($generation, $remote['rates']);
            }

            if ($generation->provider_created_at === null && isset($remote['created_at'])) {
                $generation->provider_created_at = Carbon::parse($remote['created_at']);
            }

            $remoteStatus = $remote['status'] ?? 'queued';
            $remoteRank = self::STATUS_RANK[$remoteStatus] ?? 0;
            $localRank = $failedBeforeAcceptance ? 0 : (self::STATUS_RANK[$generation->status] ?? 0);

            if ($localRank >= 3 || $remoteRank <= $localRank) {
                $generation->save();

                return $generation;
            }

            if ($remoteStatus === 'processing') {
                $generation->status = 'processing';
                if (isset($remote['started_at'])) {
                    $generation->started_at = Carbon::parse($remote['started_at']);
                }
                $generation->save();

                return $generation;
            }

            if ($remoteStatus === 'succeeded') {
                $generation->status = 'succeeded';
                $generation->error_code = null;
                $generation->error_message = null;
                if (isset($remote['started_at'])) {
                    $generation->started_at = Carbon::parse($remote['started_at']);
                }

                $generation->input_text_tokens = (int) ($remote['usage']['input_text_tokens'] ?? 0);
                $generation->input_image_tokens = (int) ($remote['usage']['input_image_tokens'] ?? 0);
                $generation->output_tokens = (int) ($remote['usage']['output_tokens'] ?? 0);
                $generation->reasoning_tokens = (int) ($remote['usage']['reasoning_tokens'] ?? 0);

                $generation->image_url = $remote['image_url'] ?? null;
                $generation->image_url_expires_at = isset($remote['image_url_expires_at'])
                    ? Carbon::parse($remote['image_url_expires_at'])
                    : null;
                $generation->completed_at = isset($remote['completed_at'])
                    ? Carbon::parse($remote['completed_at'])
                    : now();

                $usage = [
                    'input_text_tokens' => $generation->input_text_tokens,
                    'input_image_tokens' => $generation->input_image_tokens,
                    'output_tokens' => $generation->output_tokens,
                    'reasoning_tokens' => $generation->reasoning_tokens,
                ];

                $providerCost = app(PriceCalculator::class)->actual($usage, $generation->ratesArray());
                $generation->provider_cost_nano = $providerCost;
                $generation->user_cost_nano = app(PriceCalculator::class)->userPrice($providerCost);
                $generation->save();

                app(Wallet::class)->settle($generation);

                StoreGenerationImage::dispatch($generation->id)->afterCommit();

                return $generation;
            }

            if ($remoteStatus === 'failed') {
                $generation->status = 'failed';
                $generation->error_code = $remote['error']['code'] ?? 'generation_failed';
                $generation->error_message = $remote['error']['message'] ?? 'Generation failed';
                $generation->completed_at = isset($remote['completed_at'])
                    ? Carbon::parse($remote['completed_at'])
                    : now();
                $generation->provider_cost_nano = 0;
                $generation->user_cost_nano = 0;
                $generation->save();

                app(Wallet::class)->settle($generation);

                return $generation;
            }

            $generation->status = 'queued';
            $generation->save();

            return $generation;
        });
    }

    public function markSubmitFailed(Generation $generation, string $code, string $message): Generation
    {
        return DB::transaction(function () use ($generation, $code, $message) {
            $generation = Generation::whereKey($generation->id)->lockForUpdate()->firstOrFail();

            if ($generation->status !== 'pending') {
                return $generation;
            }

            $generation->status = 'failed';
            $generation->error_code = $code;
            $generation->error_message = $message;
            $generation->completed_at = now();
            $generation->provider_cost_nano = 0;
            $generation->user_cost_nano = 0;
            $generation->save();

            app(Wallet::class)->settle($generation);

            return $generation;
        });
    }

    private function fillRates(Generation $generation, array $rates): void
    {
        $generation->rate_input_text_nano_per_m = Money::fromDecimal($rates['input_text_tokens']);
        $generation->rate_input_image_nano_per_m = Money::fromDecimal($rates['input_image_tokens']);
        $generation->rate_output_nano_per_m = Money::fromDecimal($rates['output_tokens']);
        $generation->rate_reasoning_nano_per_m = Money::fromDecimal($rates['reasoning_tokens']);
    }
}
