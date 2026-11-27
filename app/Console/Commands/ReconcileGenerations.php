<?php

namespace App\Console\Commands;

use App\Generations\GenerationStateMachine;
use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ReconcileGenerations extends Command
{
    protected $signature = 'pixelforge:reconcile';

    protected $description = 'Reconcile outstanding Pixelforge generations by polling.';

    public function handle(PixelforgeClient $client, GenerationStateMachine $stateMachine): int
    {
        $generations = Generation::query()
            ->whereIn('status', ['queued', 'processing'])
            ->whereNotNull('pixelforge_id')
            ->where('updated_at', '<', now()->subMinutes(2))
            ->limit(20)
            ->get();

        foreach ($generations as $generation) {
            try {
                $remote = $client->getGeneration($generation->pixelforge_id);
                $stateMachine->apply($remote);
            } catch (\Throwable $e) {
                Log::warning('Pixelforge reconcile failed for generation '.$generation->id.': '.$e->getMessage());
            }
        }

        $pending = Generation::query()
            ->where('status', 'pending')
            ->where('created_at', '<', now()->subMinutes(20))
            ->get();

        foreach ($pending as $generation) {
            $stateMachine->markSubmitFailed(
                $generation,
                'submit_failed',
                'Submission job did not complete in time.',
            );
        }

        return self::SUCCESS;
    }
}
