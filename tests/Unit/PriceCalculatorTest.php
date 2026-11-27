<?php

namespace Tests\Unit;

use App\Pricing\PriceCalculator;
use App\Pricing\PricingTable;
use App\Support\Money;
use Tests\TestCase;

class PriceCalculatorTest extends TestCase
{
    private function pricingTable(): PricingTable
    {
        return PricingTable::fromArray([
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
        ]);
    }

    public function test_max_cost_worked_example()
    {
        $calculator = new PriceCalculator;

        $estimate = $calculator->estimate(
            $this->pricingTable(),
            str_repeat('a', 400),
            '1536x1024',
            'high',
            2,
        );

        $this->assertSame(373875000, $estimate->maxProviderNano);
        $this->assertSame(467343750, $estimate->maxUserNano);
    }

    public function test_actual_provider_cost_matches_docs_usage_example()
    {
        $calculator = new PriceCalculator;
        $pricing = $this->pricingTable();

        $providerCost = $calculator->actual([
            'input_text_tokens' => 12,
            'input_image_tokens' => 765,
            'output_tokens' => 6450,
            'reasoning_tokens' => 3184,
        ], $pricing->rates());

        $this->assertSame(305510000, $providerCost);
    }

    public function test_usage_endpoint_example_cost()
    {
        $calculator = new PriceCalculator;
        $pricing = $this->pricingTable();

        $providerCost = $calculator->actual([
            'input_text_tokens' => 41,
            'input_image_tokens' => 0,
            'output_tokens' => 3300,
            'reasoning_tokens' => 2950,
        ], $pricing->rates());

        $this->assertSame(169080000, $providerCost);
        $this->assertSame('0.169080000', Money::toDecimal($providerCost));
    }

    public function test_user_price_rounds_up_to_nanodollar()
    {
        $calculator = new PriceCalculator;

        $this->assertSame(467343750, $calculator->userPrice(373875000));
        $this->assertSame(125, $calculator->userPrice(100));
        $this->assertSame(127, $calculator->userPrice(101)); // 126.25 rounds up
    }
}
