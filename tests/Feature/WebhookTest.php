<?php

namespace Tests\Feature;

use App\Billing\Wallet;
use App\Generations\GenerationStateMachine;
use App\Jobs\ProcessWebhookEvent;
use App\Jobs\StoreGenerationImage;
use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class WebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.pixelforge.webhook_secret', 'whsec_test');
        config()->set('services.pixelforge.base_url', 'https://pixelforge.test/v1');

        Queue::fake();
    }

    private function postWebhook(array $event): void
    {
        $payload = json_encode($event);
        $timestamp = time();
        $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", 'whsec_test');

        $this->postJson('/webhooks/pixelforge', $event, [
            'Pixelforge-Signature' => "t={$timestamp},v1={$signature}",
            'Pixelforge-Delivery-Attempt' => '1',
        ]);
    }

    private function processLatestWebhook(string $eventId): void
    {
        $row = WebhookEvent::where('event_id', $eventId)->firstOrFail();
        (new ProcessWebhookEvent($row->id))->handle(app(GenerationStateMachine::class));
    }

    private function createHeldGeneration(User $user, int $maxUserNano = 100_000_000): Generation
    {
        $generation = Generation::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'prompt' => 'Test prompt',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => [],
            'status' => 'pending',
            'estimated_user_nano' => 80_000_000,
            'max_user_nano' => $maxUserNano,
            'rate_input_text_nano_per_m' => 5_000_000_000,
            'rate_input_image_nano_per_m' => 10_000_000_000,
            'rate_output_nano_per_m' => 40_000_000_000,
            'rate_reasoning_nano_per_m' => 12_500_000_000,
        ]);

        app(Wallet::class)->hold($generation);

        return $generation;
    }

    private function remoteGeneration(
        Generation $generation,
        string $status,
        array $overrides = [],
    ): array {
        $base = [
            'id' => $overrides['id'] ?? 'gen_remote_'.$generation->id,
            'object' => 'generation',
            'status' => $status,
            'prompt' => $generation->prompt,
            'size' => $generation->size,
            'quality' => $generation->quality,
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
            'created_at' => now()->subMinute()->toIso8601String(),
            'started_at' => $status === 'processing' || $status === 'succeeded' ? now()->subSeconds(30)->toIso8601String() : null,
            'completed_at' => $status === 'succeeded' || $status === 'failed' ? now()->toIso8601String() : null,
        ];

        return array_merge($base, $overrides);
    }

    public function test_successful_webhook_charges_once_and_ignores_duplicate_and_late_processing()
    {
        $user = User::factory()->create();
        app(Wallet::class)->purchase($user, Money::fromDecimal('100.00'), 'Test credits');
        $generation = $this->createHeldGeneration($user);
        $originalBalance = $user->fresh()->balance_nano;

        // Processing webhook
        $processingEvent = [
            'id' => 'evt_processing_'.$generation->id,
            'object' => 'event',
            'type' => 'generation.processing',
            'created_at' => now()->toIso8601String(),
            'data' => [
                'object' => $this->remoteGeneration($generation, 'processing'),
            ],
        ];
        $this->postWebhook($processingEvent);
        $this->processLatestWebhook($processingEvent['id']);
        $this->assertSame('processing', $generation->fresh()->status);

        // Succeeded webhook
        $succeededEvent = [
            'id' => 'evt_succeeded_'.$generation->id,
            'object' => 'event',
            'type' => 'generation.succeeded',
            'created_at' => now()->toIso8601String(),
            'data' => [
                'object' => $this->remoteGeneration($generation, 'succeeded', [
                    'id' => 'gen_remote_'.$generation->id,
                    'usage' => [
                        'input_text_tokens' => 12,
                        'input_image_tokens' => 0,
                        'output_tokens' => 100,
                        'reasoning_tokens' => 0,
                    ],
                    'image_url' => 'https://pixelforge.test/images/gen_remote_'.$generation->id.'.png',
                    'image_url_expires_at' => now()->addDay()->toIso8601String(),
                ]),
            ],
        ];

        $this->postWebhook($succeededEvent);
        $this->processLatestWebhook($succeededEvent['id']);

        $generation->refresh();

        $this->assertSame('succeeded', $generation->status);
        $this->assertSame(4_060_000, $generation->provider_cost_nano);
        $this->assertSame(5_075_000, $generation->user_cost_nano);

        $this->assertSame(1, CreditTransaction::where('generation_id', $generation->id)->where('type', 'charge')->count());
        Queue::assertPushed(StoreGenerationImage::class, fn ($job) => $job->generationId === $generation->id);
        // The $0.10 hold is released and the exact price is charged: 12 text tokens at $5/M
        // plus 100 output tokens at $40/M = $0.00406 provider cost, + 25% = $0.005075.
        $this->assertSame($originalBalance + 100_000_000 - 5_075_000, $user->fresh()->balance_nano);

        // Duplicate succeeded event
        $this->postWebhook($succeededEvent);
        $this->assertSame(1, CreditTransaction::where('generation_id', $generation->id)->where('type', 'charge')->count());

        // Late processing event
        $lateProcessing = [
            'id' => 'evt_late_processing_'.$generation->id,
            'object' => 'event',
            'type' => 'generation.processing',
            'created_at' => now()->toIso8601String(),
            'data' => [
                'object' => $this->remoteGeneration($generation, 'processing', [
                    'id' => 'gen_remote_'.$generation->id,
                ]),
            ],
        ];
        $this->postWebhook($lateProcessing);
        $this->processLatestWebhook($lateProcessing['id']);

        $this->assertSame('succeeded', $generation->fresh()->status);
        $this->assertSame(1, CreditTransaction::where('generation_id', $generation->id)->where('type', 'charge')->count());
    }

    public function test_failed_webhook_releases_hold_and_costs_zero()
    {
        $user = User::factory()->create();
        app(Wallet::class)->purchase($user, Money::fromDecimal('100.00'), 'Test credits');
        $generation = $this->createHeldGeneration($user);
        $originalBalance = $user->fresh()->balance_nano;

        $failedEvent = [
            'id' => 'evt_failed_'.$generation->id,
            'object' => 'event',
            'type' => 'generation.failed',
            'created_at' => now()->toIso8601String(),
            'data' => [
                'object' => $this->remoteGeneration($generation, 'failed', [
                    'id' => 'gen_remote_'.$generation->id,
                    'error' => [
                        'code' => 'generation_failed',
                        'message' => 'The model could not produce an image.',
                    ],
                ]),
            ],
        ];

        $this->postWebhook($failedEvent);
        $this->processLatestWebhook($failedEvent['id']);

        $generation->refresh();

        $this->assertSame('failed', $generation->status);
        $this->assertSame(0, $generation->provider_cost_nano);
        $this->assertSame(0, $generation->user_cost_nano);
        $this->assertDatabaseHas('credit_transactions', [
            'generation_id' => $generation->id,
            'type' => 'release',
        ]);
        $this->assertDatabaseMissing('credit_transactions', [
            'generation_id' => $generation->id,
            'type' => 'charge',
        ]);
        // Failed generations are free: the whole hold comes back.
        $this->assertSame($originalBalance + 100_000_000, $user->fresh()->balance_nano);
    }

    public function test_webhook_can_arrive_while_local_status_is_pending()
    {
        $user = User::factory()->create();
        app(Wallet::class)->purchase($user, Money::fromDecimal('100.00'), 'Test credits');
        $generation = $this->createHeldGeneration($user);
        $originalBalance = $user->fresh()->balance_nano;

        $succeededEvent = [
            'id' => 'evt_before_post_'.$generation->id,
            'object' => 'event',
            'type' => 'generation.succeeded',
            'created_at' => now()->toIso8601String(),
            'data' => [
                'object' => $this->remoteGeneration($generation, 'succeeded', [
                    'usage' => [
                        'input_text_tokens' => 10,
                        'input_image_tokens' => 0,
                        'output_tokens' => 50,
                        'reasoning_tokens' => 0,
                    ],
                    'image_url' => 'https://pixelforge.test/images/early.png',
                    'image_url_expires_at' => now()->addDay()->toIso8601String(),
                ]),
            ],
        ];

        $this->postWebhook($succeededEvent);
        $this->processLatestWebhook($succeededEvent['id']);

        $generation->refresh();

        $this->assertSame('succeeded', $generation->status);
        $this->assertSame('gen_remote_'.$generation->id, $generation->pixelforge_id);
        $this->assertSame(1, CreditTransaction::where('generation_id', $generation->id)->where('type', 'charge')->count());
    }

    public function test_invalid_signature_returns_400()
    {
        $payload = ['id' => 'evt_bad_1', 'type' => 'generation.processing', 'data' => ['object' => []]];

        $this->postJson('/webhooks/pixelforge', $payload, [
            'Pixelforge-Signature' => 't='.time().',v1=bad_signature',
            'Pixelforge-Delivery-Attempt' => '1',
        ])->assertStatus(400);
    }
}
