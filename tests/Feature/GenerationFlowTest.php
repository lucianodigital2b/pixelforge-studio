<?php

namespace Tests\Feature;

use App\Billing\Wallet;
use App\Generations\GenerationStateMachine;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Pixelforge\PixelforgeClient;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class GenerationFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.pixelforge.base_url', 'https://pixelforge.test/v1');
        config()->set('services.pixelforge.key', 'test-key');
        config()->set('services.pixelforge.webhook_secret', 'whsec_test');
    }

    private function pricingResponse(): array
    {
        return [
            'object' => 'pricing',
            'currency' => 'usd',
            'unit' => 'per_1m_tokens',
            'rates' => [
                'input_text_tokens' => '5.00',
                'input_image_tokens' => '10.00',
                'output_tokens' => '40.00',
                'reasoning_tokens' => '12.50',
            ],
            'tokens' => [
                'characters_per_text_token' => 4,
                'text_token_variance' => 0.15,
                'per_reference_image' => 765,
                'output' => [
                    'low' => [
                        '1024x1024' => 280,
                        '1536x1024' => 420,
                        '1024x1536' => 420,
                    ],
                    'medium' => [
                        '1024x1024' => 1100,
                        '1536x1024' => 1650,
                        '1024x1536' => 1650,
                    ],
                    'high' => [
                        '1024x1024' => 4300,
                        '1536x1024' => 6450,
                        '1024x1536' => 6450,
                    ],
                ],
                'reasoning' => [
                    'low' => ['min' => 0, 'max' => 500],
                    'medium' => ['min' => 200, 'max' => 2000],
                    'high' => ['min' => 1000, 'max' => 8000],
                ],
            ],
        ];
    }

    public function test_store_creates_pending_generation_and_hold_and_dispatches_job()
    {
        Http::fake([
            'https://pixelforge.test/v1/pricing' => Http::response($this->pricingResponse()),
        ]);

        Queue::fake();

        $user = User::factory()->create();
        app(Wallet::class)->purchase($user, Money::fromDecimal('100.00'), 'Test credits');

        $this->actingAs($user);

        $response = $this->post('/generations', [
            'prompt' => 'A lighthouse on a cliff at dawn',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => ['https://example.com/style.png'],
        ]);

        $response->assertRedirect(route('generations.index'));

        $generation = Generation::where('user_id', $user->id)->first();

        $this->assertNotNull($generation);
        $this->assertSame('pending', $generation->status);

        $this->assertDatabaseHas('credit_transactions', [
            'generation_id' => $generation->id,
            'type' => 'hold',
        ]);

        Queue::assertPushed(SubmitGeneration::class, fn ($job) => $job->generation->uuid === $generation->uuid);
    }

    public function test_store_rejects_insufficient_balance()
    {
        Http::fake([
            'https://pixelforge.test/v1/pricing' => Http::response($this->pricingResponse()),
        ]);

        Queue::fake();

        $user = User::factory()->create();
        $user->forceFill(['balance_nano' => 100_000_000])->save();

        $this->actingAs($user);

        $response = $this->post('/generations', [
            'prompt' => str_repeat('a', 4000),
            'size' => '1536x1024',
            'quality' => 'high',
            'reference_images' => [
                'https://example.com/1.png',
                'https://example.com/2.png',
                'https://example.com/3.png',
                'https://example.com/4.png',
            ],
        ]);

        $response->assertSessionHasErrors('balance');
        $this->assertDatabaseCount('generations', 0);
    }

    public function test_submit_job_accepts_202_and_sets_pixelforge_id()
    {
        $user = User::factory()->create();
        app(Wallet::class)->purchase($user, Money::fromDecimal('100.00'), 'Test credits');

        $generation = Generation::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'prompt' => 'Test prompt',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => [],
            'status' => 'pending',
            'estimated_user_nano' => 100000,
            'max_user_nano' => 100000000,
            'rate_input_text_nano_per_m' => 5_000_000_000,
            'rate_input_image_nano_per_m' => 10_000_000_000,
            'rate_output_nano_per_m' => 40_000_000_000,
            'rate_reasoning_nano_per_m' => 12_500_000_000,
        ]);

        app(Wallet::class)->hold($generation);

        Http::fake([
            'https://pixelforge.test/v1/generations' => Http::response([
                'id' => 'gen_remote_202',
                'object' => 'generation',
                'status' => 'queued',
                'prompt' => 'Test prompt',
                'size' => '1024x1024',
                'quality' => 'medium',
                'reference_images' => [],
                'metadata' => ['generation_uuid' => $generation->uuid],
                'image_url' => null,
                'image_url_expires_at' => null,
                'usage' => null,
                'rates' => [
                    'input_text_tokens' => '5.00',
                    'input_image_tokens' => '10.00',
                    'output_tokens' => '40.00',
                    'reasoning_tokens' => '12.50',
                ],
                'error' => null,
                'created_at' => now()->toIso8601String(),
                'started_at' => null,
                'completed_at' => null,
            ], 202),
        ]);

        $job = new SubmitGeneration($generation);
        $job->handle(app(PixelforgeClient::class), app(GenerationStateMachine::class));

        $generation->refresh();

        $this->assertSame('queued', $generation->status);
        $this->assertSame('gen_remote_202', $generation->pixelforge_id);
    }

    public function test_submit_job_releases_on_concurrency_limit()
    {
        Queue::fake();

        $user = User::factory()->create();
        app(Wallet::class)->purchase($user, Money::fromDecimal('100.00'), 'Test credits');

        $generation = Generation::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'prompt' => 'Test prompt',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => [],
            'status' => 'pending',
            'estimated_user_nano' => 100000,
            'max_user_nano' => 100000000,
            'rate_input_text_nano_per_m' => 5_000_000_000,
            'rate_input_image_nano_per_m' => 10_000_000_000,
            'rate_output_nano_per_m' => 40_000_000_000,
            'rate_reasoning_nano_per_m' => 12_500_000_000,
        ]);

        app(Wallet::class)->hold($generation);

        Http::fake([
            'https://pixelforge.test/v1/generations' => Http::response([
                'error' => [
                    'type' => 'rate_limit_error',
                    'code' => 'concurrency_limit_exceeded',
                    'message' => 'Too many generations queued or processing. Retry once one finishes.',
                ],
            ], 429, ['Retry-After' => 5]),
        ]);

        $job = new SubmitGeneration($generation);
        $job->withFakeQueueInteractions();
        $job->handle(app(PixelforgeClient::class), app(GenerationStateMachine::class));

        $job->assertReleased(5);
        $this->assertSame('pending', $generation->fresh()->status);
    }

    public function test_submit_job_marks_failed_on_content_policy_violation()
    {
        $user = User::factory()->create();
        app(Wallet::class)->purchase($user, Money::fromDecimal('100.00'), 'Test credits');

        $generation = Generation::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'prompt' => '[blocked] Test prompt',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => [],
            'status' => 'pending',
            'estimated_user_nano' => 100000,
            'max_user_nano' => 100000000,
            'rate_input_text_nano_per_m' => 5_000_000_000,
            'rate_input_image_nano_per_m' => 10_000_000_000,
            'rate_output_nano_per_m' => 40_000_000_000,
            'rate_reasoning_nano_per_m' => 12_500_000_000,
        ]);

        app(Wallet::class)->hold($generation);

        Http::fake([
            'https://pixelforge.test/v1/generations' => Http::response([
                'error' => [
                    'type' => 'invalid_request_error',
                    'code' => 'content_policy_violation',
                    'message' => 'The prompt was rejected.',
                ],
            ], 400),
        ]);

        $job = new SubmitGeneration($generation);
        $job->handle(app(PixelforgeClient::class), app(GenerationStateMachine::class));

        $generation->refresh();

        $this->assertSame('failed', $generation->status);
        $this->assertSame('content_policy_violation', $generation->error_code);

        $this->assertDatabaseHas('credit_transactions', [
            'generation_id' => $generation->id,
            'type' => 'release',
        ]);
        $this->assertDatabaseMissing('credit_transactions', [
            'generation_id' => $generation->id,
            'type' => 'charge',
        ]);
    }
}
