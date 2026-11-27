<?php

namespace App\Pixelforge;

final class WebhookSignature
{
    public static function verify(
        string $header,
        string $payload,
        string $secret,
        int $now,
        int $tolerance = 300,
    ): bool {
        $parts = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', $part, 2), 2, '');
            $parts[$key] = $value;
        }

        $timestamp = (int) ($parts['t'] ?? 0);
        $signature = $parts['v1'] ?? '';

        if ($timestamp === 0 || $signature === '') {
            return false;
        }

        if (abs($now - $timestamp) > $tolerance) {
            return false;
        }

        $expected = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);

        return hash_equals($expected, $signature);
    }
}
