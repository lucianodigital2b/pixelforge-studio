<?php

namespace App\Pricing;

use App\Support\Money;

final class PricingTable
{
    public function __construct(
        public readonly int $inputTextRateNanoPerM,
        public readonly int $inputImageRateNanoPerM,
        public readonly int $outputRateNanoPerM,
        public readonly int $reasoningRateNanoPerM,
        public readonly int $charactersPerTextToken,
        public readonly string $textTokenVariance,
        public readonly int $perReferenceImage,
        public readonly array $outputTokens,
        public readonly array $reasoningRange,
    ) {}

    public static function fromArray(array $data): self
    {
        $rates = $data['rates'];
        $tokens = $data['tokens'];

        return new self(
            inputTextRateNanoPerM: Money::fromDecimal($rates['input_text_tokens']),
            inputImageRateNanoPerM: Money::fromDecimal($rates['input_image_tokens']),
            outputRateNanoPerM: Money::fromDecimal($rates['output_tokens']),
            reasoningRateNanoPerM: Money::fromDecimal($rates['reasoning_tokens']),
            charactersPerTextToken: (int) $tokens['characters_per_text_token'],
            textTokenVariance: (string) $tokens['text_token_variance'],
            perReferenceImage: (int) $tokens['per_reference_image'],
            outputTokens: $tokens['output'],
            reasoningRange: $tokens['reasoning'],
        );
    }

    public function outputTokensFor(string $quality, string $size): int
    {
        return (int) ($this->outputTokens[$quality][$size] ?? 0);
    }

    public function reasoningMin(string $quality): int
    {
        return (int) ($this->reasoningRange[$quality]['min'] ?? 0);
    }

    public function reasoningMax(string $quality): int
    {
        return (int) ($this->reasoningRange[$quality]['max'] ?? 0);
    }

    public function rates(): array
    {
        return [
            'input_text_tokens' => $this->inputTextRateNanoPerM,
            'input_image_tokens' => $this->inputImageRateNanoPerM,
            'output_tokens' => $this->outputRateNanoPerM,
            'reasoning_tokens' => $this->reasoningRateNanoPerM,
        ];
    }
}
