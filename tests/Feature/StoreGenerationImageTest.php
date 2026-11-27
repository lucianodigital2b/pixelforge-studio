<?php

namespace Tests\Feature;

use App\Jobs\StoreGenerationImage;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class StoreGenerationImageTest extends TestCase
{
    use RefreshDatabase;

    private function succeededGeneration(array $overrides = []): Generation
    {
        return Generation::create(array_merge([
            'uuid' => (string) Str::uuid(),
            'user_id' => User::factory()->create()->id,
            'prompt' => 'A lighthouse',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => [],
            'status' => 'succeeded',
            'estimated_user_nano' => 1,
            'max_user_nano' => 1,
            'image_url' => 'https://pixelforge.test/images/gen_1.png?signature=abc',
            'image_url_expires_at' => now()->addDay(),
            'completed_at' => now(),
        ], $overrides));
    }

    public function test_it_stores_the_png_and_serves_our_copy()
    {
        Storage::fake('public');
        Http::fake(['pixelforge.test/*' => Http::response('png-bytes', 200, ['Content-Type' => 'image/png'])]);
        $generation = $this->succeededGeneration();

        (new StoreGenerationImage($generation->id))->handle();

        $generation->refresh();
        $this->assertSame("generations/{$generation->uuid}.png", $generation->image_path);
        Storage::disk('public')->assertExists($generation->image_path);
        $this->assertSame(Storage::disk('public')->url($generation->image_path), $generation->display_image_url);
    }

    public function test_a_failed_download_throws_so_the_job_is_retried()
    {
        Storage::fake('public');
        Http::fake(['pixelforge.test/*' => Http::response('', 503)]);
        $generation = $this->succeededGeneration();

        $this->expectException(RuntimeException::class);

        (new StoreGenerationImage($generation->id))->handle();
    }

    public function test_an_expired_url_is_not_fetched_and_nothing_is_shown()
    {
        Storage::fake('public');
        Http::fake();
        $generation = $this->succeededGeneration(['image_url_expires_at' => now()->subMinute()]);

        (new StoreGenerationImage($generation->id))->handle();

        Http::assertNothingSent();
        $this->assertNull($generation->fresh()->image_path);
        $this->assertNull($generation->fresh()->display_image_url);
    }
}
