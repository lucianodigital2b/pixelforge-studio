<?php

namespace App\Pricing;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Pixelforge's published rates and token rules (GET /v1/pricing). Rates can
 * change, so they are read from the API (cached briefly) instead of hardcoded.
 * The raw JSON is cached, not the object: the cache doesn't unserialize classes.
 */
final class PixelforgePricing
{
    public function table(): PricingTable
    {
        $data = Cache::remember('pixelforge_pricing', 600, function (): array {
            $response = Http::baseUrl(rtrim(config('services.pixelforge.base_url'), '/').'/')
                ->acceptJson()
                ->timeout(15)
                ->get('pricing');

            if ($response->failed()) {
                throw new RuntimeException('Unable to fetch Pixelforge pricing: '.$response->status());
            }

            return $response->json();
        });

        return PricingTable::fromArray($data);
    }
}
