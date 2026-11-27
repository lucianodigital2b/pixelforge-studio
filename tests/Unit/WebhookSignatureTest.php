<?php

namespace Tests\Unit;

use App\Pixelforge\WebhookSignature;
use PHPUnit\Framework\TestCase;

class WebhookSignatureTest extends TestCase
{
    public function test_valid_signature_passes()
    {
        $payload = '{"hello":"world"}';
        $secret = 'whsec_test';
        $timestamp = time();
        $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);
        $header = "t={$timestamp},v1={$signature}";

        $this->assertTrue(WebhookSignature::verify($header, $payload, $secret, $timestamp));
    }

    public function test_wrong_secret_fails()
    {
        $payload = '{"hello":"world"}';
        $secret = 'whsec_test';
        $timestamp = time();
        $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);
        $header = "t={$timestamp},v1={$signature}";

        $this->assertFalse(WebhookSignature::verify($header, $payload, 'wrong_secret', $timestamp));
    }

    public function test_tampered_body_fails()
    {
        $payload = '{"hello":"world"}';
        $secret = 'whsec_test';
        $timestamp = time();
        $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);
        $header = "t={$timestamp},v1={$signature}";

        $this->assertFalse(WebhookSignature::verify($header, '{"hello":"tampered"}', $secret, $timestamp));
    }

    public function test_old_timestamp_fails()
    {
        $payload = '{"hello":"world"}';
        $secret = 'whsec_test';
        $timestamp = time() - 301;
        $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);
        $header = "t={$timestamp},v1={$signature}";

        $this->assertFalse(WebhookSignature::verify($header, $payload, $secret, time()));
    }
}
