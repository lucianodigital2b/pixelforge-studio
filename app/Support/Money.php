<?php

namespace App\Support;

use InvalidArgumentException;

final class Money
{
    /**
     * Convert an exact USD decimal string to integer nanodollars.
     *
     * @throws InvalidArgumentException if more than 9 decimal places would be lost.
     */
    public static function fromDecimal(string $usd): int
    {
        if (preg_match('/^-?\d+\.(\d+)$/', $usd, $matches) === 1 && strlen($matches[1]) > 9) {
            throw new InvalidArgumentException('Amount must not have more than 9 decimal places.');
        }

        return (int) bcmul($usd, '1000000000', 0);
    }

    /**
     * Convert integer nanodollars to a 9-decimal USD string.
     */
    public static function toDecimal(int $nano): string
    {
        return bcdiv((string) $nano, '1000000000', 9);
    }

    /**
     * Format nanodollars for display only (never stored): 4 decimals, or 6 for
     * amounts under $0.0001 so tiny costs don't show as $0.0000. Rounds half up.
     */
    public static function format(int $nano): string
    {
        $decimals = ($nano !== 0 && abs($nano) < 100_000) ? 6 : 4;
        $step = 10 ** (9 - $decimals);
        $rounded = intdiv(abs($nano) + intdiv($step, 2), $step) * $step;
        $amount = bcdiv((string) $rounded, '1000000000', $decimals);

        return ($nano < 0 ? '-$' : '$').$amount;
    }
}
