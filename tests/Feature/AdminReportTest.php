<?php

namespace Tests\Feature;

use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.pixelforge.base_url', 'https://pixelforge.test/v1');
        config()->set('services.pixelforge.key', 'test-key');
        config()->set('services.pixelforge.webhook_secret', 'whsec_test');

        Cache::flush();
    }

    public function test_non_admin_cannot_visit_report()
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/admin/report')->assertForbidden();
    }

    public function test_admin_can_see_report_totals()
    {
        Http::fake([
            'https://pixelforge.test/v1/usage*' => Http::response([
                'object' => 'usage',
                'start_date' => now()->subDays(14)->toDateString(),
                'end_date' => now()->toDateString(),
                'data' => [],
            ]),
        ]);

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $user = User::factory()->create();

        Generation::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'pixelforge_id' => 'gen_report_1',
            'prompt' => 'Report test',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => [],
            'status' => 'succeeded',
            'estimated_user_nano' => 100000,
            'max_user_nano' => 100000,
            'rate_input_text_nano_per_m' => 5_000_000_000,
            'rate_input_image_nano_per_m' => 10_000_000_000,
            'rate_output_nano_per_m' => 40_000_000_000,
            'rate_reasoning_nano_per_m' => 12_500_000_000,
            'provider_cost_nano' => 1000,
            'user_cost_nano' => 1250,
            'completed_at' => now(),
        ]);

        $this->actingAs($admin)->get('/admin/report')->assertOk()->assertSee('Total');
    }
}
