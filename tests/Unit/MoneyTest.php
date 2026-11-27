<?php

namespace Tests\Unit;

use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_from_decimal_round_trips_exact_values()
    {
        $this->assertSame(46125000, Money::fromDecimal('0.046125000'));
        $this->assertSame('0.046125000', Money::toDecimal(46125000));
    }

    public function test_from_decimal_rejects_more_than_nine_decimal_places()
    {
        $this->expectException(InvalidArgumentException::class);
        Money::fromDecimal('0.0000000001');
    }

    public function test_format_uses_four_or_six_decimals()
    {
        $this->assertSame('$0.0461', Money::format(46125000));
        $this->assertSame('$0.000046', Money::format(46000));
        $this->assertSame('$2.0000', Money::format(2000000000));
        $this->assertSame('$0.0000', Money::format(0));
    }
}
