<?php

namespace App\Http\Controllers;

use App\Billing\Wallet;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Pricing\PixelforgePricing;
use App\Pricing\PriceCalculator;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class GenerationController extends Controller
{
    private const SIZES = ['1024x1024', '1536x1024', '1024x1536'];

    private const QUALITIES = ['low', 'medium', 'high'];

    public function create(): Response
    {
        return Inertia::render('generations/Create', [
            'sizes' => self::SIZES,
            'qualities' => self::QUALITIES,
        ]);
    }

    public function estimate(
        Request $request,
        PixelforgePricing $pricing,
        PriceCalculator $calculator,
    ) {
        $data = $request->validate([
            'prompt' => ['nullable', 'string', 'max:4000'],
            'size' => ['required', 'string', Rule::in(self::SIZES)],
            'quality' => ['required', 'string', Rule::in(self::QUALITIES)],
            'refs' => ['required', 'integer', 'min:0', 'max:4'],
        ]);

        $estimate = $calculator->estimate(
            $pricing->table(),
            $data['prompt'] ?? '',
            $data['size'],
            $data['quality'],
            (int) $data['refs'],
        );

        return response()->json([
            'typical_provider_nano' => $estimate->typicalProviderNano,
            'typical_user_nano' => $estimate->typicalUserNano,
            'min_provider_nano' => $estimate->minProviderNano,
            'min_user_nano' => $estimate->minUserNano,
            'max_provider_nano' => $estimate->maxProviderNano,
            'max_user_nano' => $estimate->maxUserNano,
            'typical_user' => Money::format($estimate->typicalUserNano),
            'min_user' => Money::format($estimate->minUserNano),
            'max_user' => Money::format($estimate->maxUserNano),
            'typical_tokens' => $estimate->typicalTokens,
            'min_tokens' => $estimate->minTokens,
            'max_tokens' => $estimate->maxTokens,
        ]);
    }

    public function index(Request $request): Response
    {
        $generations = $request->user()
            ->generations()
            ->latest('created_at')
            ->paginate(24);

        return Inertia::render('generations/Index', [
            'generations' => $generations,
        ]);
    }

    public function store(
        Request $request,
        PixelforgePricing $pricing,
        PriceCalculator $calculator,
    ) {
        $data = $request->validate([
            'prompt' => ['required', 'string', 'max:4000'],
            'size' => ['required', 'string', Rule::in(self::SIZES)],
            'quality' => ['required', 'string', Rule::in(self::QUALITIES)],
            'reference_images' => ['present', 'array', 'max:4'],
            'reference_images.*' => ['url:http,https'],
        ]);

        $pricingTable = $pricing->table();
        $estimate = $calculator->estimate(
            $pricingTable,
            $data['prompt'],
            $data['size'],
            $data['quality'],
            count($data['reference_images'] ?? []),
        );

        $user = $request->user();

        $generation = DB::transaction(function () use ($user, $data, $estimate, $pricingTable) {
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($lockedUser->balance_nano < $estimate->maxUserNano) {
                throw ValidationException::withMessages([
                    'balance' => 'Insufficient credits. This generation can cost up to '.Money::format($estimate->maxUserNano).'.',
                ]);
            }

            $generation = Generation::create([
                'uuid' => (string) Str::uuid(),
                'user_id' => $lockedUser->id,
                'prompt' => $data['prompt'],
                'size' => $data['size'],
                'quality' => $data['quality'],
                'reference_images' => $data['reference_images'] ?? [],
                'status' => 'pending',
                'estimated_user_nano' => $estimate->typicalUserNano,
                'max_user_nano' => $estimate->maxUserNano,
                'rate_input_text_nano_per_m' => $pricingTable->inputTextRateNanoPerM,
                'rate_input_image_nano_per_m' => $pricingTable->inputImageRateNanoPerM,
                'rate_output_nano_per_m' => $pricingTable->outputRateNanoPerM,
                'rate_reasoning_nano_per_m' => $pricingTable->reasoningRateNanoPerM,
            ]);

            app(Wallet::class)->hold($generation);

            return $generation;
        });

        SubmitGeneration::dispatch($generation)->afterCommit();

        return to_route('generations.index')->with('flash', [
            'type' => 'success',
            'message' => 'Generation submitted.',
        ]);
    }
}
