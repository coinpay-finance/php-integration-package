<?php

namespace Coinpay\Finance\Tests;

use Coinpay\Finance\CoinPayWebhookVerifier;
use PHPUnit\Framework\TestCase;

class CoinPayWebhookVerifierTest extends TestCase
{
    private const SECRET = 'whsec_test_secret';

    public function testVerifyAcceptsAValidSignature(): void
    {
        $rawBody = '{"status":"completed","transaction_id":"tx_1","amount":10,"reason":null,"transaction_hash":"0xabc"}';
        $timestamp = (string) time();
        $deliveryId = 'a1a2a3a4-0000-0000-0000-000000000000';

        $signature = CoinPayWebhookVerifier::sign($rawBody, $timestamp, $deliveryId, self::SECRET);

        $this->assertTrue(
            CoinPayWebhookVerifier::verify($rawBody, $timestamp, $deliveryId, self::SECRET, $signature)
        );
    }

    public function testVerifyRejectsATamperedBody(): void
    {
        $rawBody = '{"amount":10}';
        $timestamp = (string) time();
        $deliveryId = 'delivery-1';

        $signature = CoinPayWebhookVerifier::sign($rawBody, $timestamp, $deliveryId, self::SECRET);

        $tamperedBody = '{"amount":10000}';

        $this->assertFalse(
            CoinPayWebhookVerifier::verify($tamperedBody, $timestamp, $deliveryId, self::SECRET, $signature)
        );
    }

    public function testVerifyRejectsAWrongSecret(): void
    {
        $rawBody = '{"amount":10}';
        $timestamp = (string) time();
        $deliveryId = 'delivery-1';

        $signature = CoinPayWebhookVerifier::sign($rawBody, $timestamp, $deliveryId, self::SECRET);

        $this->assertFalse(
            CoinPayWebhookVerifier::verify($rawBody, $timestamp, $deliveryId, 'a-different-secret', $signature)
        );
    }

    public function testVerifyRejectsAMissingSignature(): void
    {
        $rawBody = '{"amount":10}';
        $timestamp = (string) time();

        $this->assertFalse(
            CoinPayWebhookVerifier::verify($rawBody, $timestamp, 'delivery-1', self::SECRET, null)
        );
        $this->assertFalse(
            CoinPayWebhookVerifier::verify($rawBody, $timestamp, 'delivery-1', self::SECRET, '')
        );
    }

    public function testVerifyRejectsATimestampOutsideTolerance(): void
    {
        $rawBody = '{"amount":10}';
        $deliveryId = 'delivery-1';
        $staleTimestamp = (string) (time() - CoinPayWebhookVerifier::TOLERANCE_SECONDS - 1);

        $signature = CoinPayWebhookVerifier::sign($rawBody, $staleTimestamp, $deliveryId, self::SECRET);

        $this->assertFalse(
            CoinPayWebhookVerifier::verify($rawBody, $staleTimestamp, $deliveryId, self::SECRET, $signature)
        );
    }

    public function testVerifyRejectsAFutureTimestampOutsideTolerance(): void
    {
        $rawBody = '{"amount":10}';
        $deliveryId = 'delivery-1';
        $futureTimestamp = (string) (time() + CoinPayWebhookVerifier::TOLERANCE_SECONDS + 1);

        $signature = CoinPayWebhookVerifier::sign($rawBody, $futureTimestamp, $deliveryId, self::SECRET);

        $this->assertFalse(
            CoinPayWebhookVerifier::verify($rawBody, $futureTimestamp, $deliveryId, self::SECRET, $signature)
        );
    }

    public function testVerifyAcceptsATimestampAtTheEdgeOfTolerance(): void
    {
        $rawBody = '{"amount":10}';
        $deliveryId = 'delivery-1';
        $edgeTimestamp = (string) (time() - CoinPayWebhookVerifier::TOLERANCE_SECONDS);

        $signature = CoinPayWebhookVerifier::sign($rawBody, $edgeTimestamp, $deliveryId, self::SECRET);

        $this->assertTrue(
            CoinPayWebhookVerifier::verify($rawBody, $edgeTimestamp, $deliveryId, self::SECRET, $signature)
        );
    }

    public function testVerifyRejectsANonNumericTimestamp(): void
    {
        $rawBody = '{"amount":10}';
        $deliveryId = 'delivery-1';

        $signature = CoinPayWebhookVerifier::sign($rawBody, 'not-a-timestamp', $deliveryId, self::SECRET);

        $this->assertFalse(
            CoinPayWebhookVerifier::verify($rawBody, 'not-a-timestamp', $deliveryId, self::SECRET, $signature)
        );
    }

    public function testDifferentDeliveryIdsProduceDifferentSignaturesForTheSamePayload(): void
    {
        $rawBody = '{"amount":10}';
        $timestamp = (string) time();

        $signatureA = CoinPayWebhookVerifier::sign($rawBody, $timestamp, 'delivery-a', self::SECRET);
        $signatureB = CoinPayWebhookVerifier::sign($rawBody, $timestamp, 'delivery-b', self::SECRET);

        $this->assertNotSame($signatureA, $signatureB);

        // A signature minted for delivery-a must not verify under delivery-b (replay protection).
        $this->assertFalse(
            CoinPayWebhookVerifier::verify($rawBody, $timestamp, 'delivery-b', self::SECRET, $signatureA)
        );
    }

    public function testSignatureHasTheVersionedPrefix(): void
    {
        $signature = CoinPayWebhookVerifier::sign('{}', (string) time(), 'delivery-1', self::SECRET);

        $this->assertStringStartsWith('v1=', $signature);
    }

    public function testSignatureMatchesAKnownHmacVector(): void
    {
        // Confirms this implementation matches the CoinPay core WebhookSignature service exactly:
        // hash_hmac('sha256', "{timestamp}.{deliveryId}.{rawBody}", $secret), prefixed with "v1=".
        $rawBody = '{"status":"completed"}';
        $timestamp = '1700000000';
        $deliveryId = 'delivery-xyz';
        $secret = 'my-secret';

        $expected = 'v1=' . hash_hmac('sha256', $timestamp . '.' . $deliveryId . '.' . $rawBody, $secret);

        $this->assertSame($expected, CoinPayWebhookVerifier::sign($rawBody, $timestamp, $deliveryId, $secret));
    }

    public function testVerifyLegacyAcceptsAMatchingSecret(): void
    {
        $this->assertTrue(CoinPayWebhookVerifier::verifyLegacy(self::SECRET, self::SECRET));
    }

    public function testVerifyLegacyRejectsAMismatchedSecret(): void
    {
        $this->assertFalse(CoinPayWebhookVerifier::verifyLegacy(self::SECRET, 'wrong-secret'));
    }

    public function testVerifyLegacyRejectsAMissingProvidedSecret(): void
    {
        $this->assertFalse(CoinPayWebhookVerifier::verifyLegacy(self::SECRET, null));
        $this->assertFalse(CoinPayWebhookVerifier::verifyLegacy(self::SECRET, ''));
    }

    public function testVerifyLegacyRejectsAnUnconfiguredSecret(): void
    {
        $this->assertFalse(CoinPayWebhookVerifier::verifyLegacy('', 'anything'));
    }
}
