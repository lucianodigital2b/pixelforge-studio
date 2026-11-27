<?php

namespace App\Jobs;

use App\Models\Generation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Copies a succeeded generation's PNG to our public disk. Pixelforge's signed
 * image_url stops working 24 hours after the generation completes, and a fresh
 * URL from the API expires at the same moment, so the copy is the only way to
 * keep showing the image. Billing never depends on this job.
 */
class StoreGenerationImage implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;

    public function __construct(public int $generationId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 30, 120, 600];
    }

    public function handle(): void
    {
        $generation = Generation::find($this->generationId);

        if (! $generation
            || $generation->status !== 'succeeded'
            || $generation->image_path !== null
            || $generation->image_url === null
            || $generation->image_url_expires_at?->isPast()) {
            return;
        }

        $response = Http::timeout(30)->get($generation->image_url);

        if (! $response->successful()) {
            throw new RuntimeException("Image download failed with HTTP {$response->status()}.");
        }

        $path = "generations/{$generation->uuid}.png";
        Storage::disk('public')->put($path, $response->body());

        $generation->image_path = $path;
        $generation->save();
    }
}
