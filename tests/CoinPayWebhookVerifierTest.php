<?php

namespace Coinpay\Finance\Tests;

use Coinpay\Finance\CoinPayWebhookVerifier;
use PHPUnit\Framework\TestCase;

class CoinPayWebhookVerifierTest extends TestCase
{
    public function testCurrentSignatureAndTampering(): void
    {
        $secret = str_repeat('a', 32);
        $body = '{"invoice_id":"inv_12345678901234567890"}';
        $timestamp = (string) time();
        $signature = hash_hmac('sha256', $timestamp . '.' . $body, $secret);
        $header = 't=' . $timestamp . ',v1=' . $signature;

        self::assertTrue(CoinPayWebhookVerifier::verify($body, $header, $secret));
        self::assertFalse(CoinPayWebhookVerifier::verify($body . ' ', $header, $secret));
        self::assertFalse(CoinPayWebhookVerifier::verify($body, $header, 'short'));
        self::assertFalse(CoinPayWebhookVerifier::verify($body, $header, $secret, time() + 301));
    }
}
