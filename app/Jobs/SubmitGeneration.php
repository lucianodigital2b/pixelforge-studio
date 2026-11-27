<?php

namespace App\Jobs;

use App\Generations\GenerationStateMachine;
use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeException;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class SubmitGeneration implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(public Generation $generation) {}

    /**
     * Retryable errors (rate limit, concurrency limit, overload, network) release the
     * job back to the queue instead of failing it, honouring Retry-After. Instead of
     * counting attempts we give up after a time budget, so waiting for a free
     * concurrency slot doesn't burn through a small retry count. Every attempt reuses
     * the generation's uuid as Idempotency-Key, so a retry never creates a second one.
     */
    public function retryUntil(): DateTimeInterface
    {
        return $this->generation->created_at->addMinutes(
            (int) config('pixelforge.submit_timeout_minutes', 15),
        );
    }

    public function handle(PixelforgeClient $client, GenerationStateMachine $stateMachine): void
    {
        $generation = $this->generation->fresh();

        if (! $generation || $generation->status !== 'pending') {
            return;
        }

        try {
            $remote = $client->createGeneration($generation);
            $stateMachine->apply($remote);
        } catch (PixelforgeException $e) {
            if ($e->isRetryable()) {
                $this->release($e->retryAfter ?? $this->backoffSeconds());

                return;
            }

            $stateMachine->markSubmitFailed(
                $generation,
                $e->errorCode ?? 'submit_failed',
                $e->getMessage(),
            );
        }
    }

    public function failed(Throwable $e): void
    {
        $generation = $this->generation->fresh();

        if ($generation && $generation->status === 'pending') {
            app(GenerationStateMachine::class)->markSubmitFailed(
                $generation,
                'submit_failed',
                'Submission failed: '.$e->getMessage(),
            );
        }
    }

    private function backoffSeconds(): int
    {
        $seconds = min(60, 2 ** min($this->attempts(), 5));
        $seconds += random_int(0, 5);

        return min(60, $seconds);
    }
}
