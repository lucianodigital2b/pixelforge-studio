<?php

namespace App\Pricing;

final class Estimate
{
    public function __construct(
        public readonly array $typicalTokens,
        public readonly int $typicalProviderNano,
        public readonly int $typicalUserNano,
        public readonly array $minTokens,
        public readonly int $minProviderNano,
        public readonly int $minUserNano,
        public readonly array $maxTokens,
        public readonly int $maxProviderNano,
        public readonly int $maxUserNano,
    ) {}
}
