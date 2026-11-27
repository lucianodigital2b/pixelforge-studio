<?php

namespace App\Pricing;

final class PriceCalculator
{
    public function estimate(
        PricingTable $pricing,
        string $prompt,
        string $size,
        string $quality,
        int $referenceImageCount,
    ): Estimate {
        $textEstimate = (int) ceil(mb_strlen($prompt) / $pricing->charactersPerTextToken);
        $imageTokens = $referenceImageCount * $pricing->perReferenceImage;
        $outputTokens = $pricing->outputTokensFor($quality, $size);
        $reasoningMin = $pricing->reasoningMin($quality);
        $reasoningMax = $pricing->reasoningMax($quality);
        $reasoningMid = (int) ceil(($reasoningMin + $reasoningMax) / 2);

        $percent = (int) bcmul($pricing->textTokenVariance, '100', 0);
        $textMin = intdiv($textEstimate * (100 - $percent), 100);
        $textMax = intdiv($textEstimate * (100 + $percent) + 99, 100);

        $typicalTokens = [
            'input_text_tokens' => $textEstimate,
            'input_image_tokens' => $imageTokens,
            'output_tokens' => $outputTokens,
            'reasoning_tokens' => $reasoningMid,
        ];
        $minTokens = [
            'input_text_tokens' => $textMin,
            'input_image_tokens' => $imageTokens,
            'output_tokens' => $outputTokens,
            'reasoning_tokens' => $reasoningMin,
        ];
        $maxTokens = [
            'input_text_tokens' => $textMax,
            'input_image_tokens' => $imageTokens,
            'output_tokens' => $outputTokens,
            'reasoning_tokens' => $reasoningMax,
        ];

        $rates = $pricing->rates();

        $typicalProvider = $this->actual($typicalTokens, $rates);
        $maxProvider = $this->actual($maxTokens, $rates);
        $minProvider = $this->actual($minTokens, $rates);

        return new Estimate(
            typicalTokens: $typicalTokens,
            typicalProviderNano: $typicalProvider,
            typicalUserNano: $this->userPrice($typicalProvider),
            minTokens: $minTokens,
            minProviderNano: $minProvider,
            minUserNano: $this->userPrice($minProvider),
            maxTokens: $maxTokens,
            maxProviderNano: $maxProvider,
            maxUserNano: $this->userPrice($maxProvider),
        );
    }

    /**
     * Compute exact provider cost from final usage and the generation's rates.
     *
     * Cost is sum(tokens * rate_nano_per_m) / 1,000,000.
     * If the division is not exact, the result is rounded UP to the next nanodollar.
     */
    public function actual(array $usage, array $ratesNanoPerM): int
    {
        $numerator = 0;
        $keys = ['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'];

        foreach ($keys as $key) {
            $tokens = (int) ($usage[$key] ?? 0);
            $rate = (int) ($ratesNanoPerM[$key] ?? 0);
            $numerator += $tokens * $rate;
        }

        if ($numerator % 1_000_000 === 0) {
            return intdiv($numerator, 1_000_000);
        }

        return intdiv($numerator, 1_000_000) + 1;
    }

    /**
     * User price is provider cost plus the configured markup percentage,
     * rounded up to the nearest nanodollar.
     */
    public function userPrice(int $providerNano): int
    {
        $markup = (int) config('pixelforge.markup_percent', 25);

        return intdiv($providerNano * (100 + $markup) + 99, 100);
    }
}
