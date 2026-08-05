<?php

namespace Coinpay\Finance;

/**
 * Verifies that an incoming CoinPay webhook request is authentic.
 *
 * Two schemes exist:
 *
 * - Current (HMAC-SHA256): the request carries `X-Coinpay-Signature: v1=<hex-hmac-sha256>`,
 *   `X-Coinpay-Timestamp: <unix-seconds>` and `X-Coinpay-Delivery: <uuid>` headers. The
 *   signature covers "{timestamp}.{deliveryId}.{rawBody}". Use verify() for this scheme.
 *
 * - Legacy (deprecated but still accepted by CoinPay): a static shared secret sent as the
 *   `SECRET` header, compared directly against the merchant's configured webhook secret.
 *   Use verifyLegacy() for this scheme. Prefer the HMAC scheme for any new integration.
 *
 * This class is dependency-free by design, in keeping with the rest of this package.
 */
class CoinPayWebhookVerifier
{
    public const HEADER_SIGNATURE = 'X-Coinpay-Signature';
    public const HEADER_TIMESTAMP = 'X-Coinpay-Timestamp';
    public const HEADER_DELIVERY = 'X-Coinpay-Delivery';

    public const ALGORITHM = 'sha256';
    public const VERSION = 'v1';

    /**
     * Seconds a signed request stays acceptable. Bounds the replay window for a
     * captured-but-unseen delivery.
     */
    public const TOLERANCE_SECONDS = 300;

    /**
     * Verify an HMAC-signed webhook delivery.
     *
     * Recomputes the expected signature over the raw request body and compares it against
     * the provided one using a constant-time comparison, and rejects the request if the
     * timestamp falls outside the +/-300 second tolerance window (guards against replay).
     *
     * @param string $rawBody The raw, unparsed request body exactly as received
     *                        (e.g. `file_get_contents('php://input')` — do NOT use a
     *                        re-encoded/re-serialized body, it will not match).
     * @param string $timestamp The value of the X-Coinpay-Timestamp header (unix seconds).
     * @param string $deliveryId The value of the X-Coinpay-Delivery header.
     * @param string $secret Your CoinPay webhook signing secret.
     * @param string|null $providedSignature The value of the X-Coinpay-Signature header
     *                                        (e.g. "v1=abcdef...").
     *
     * @return bool True if the signature is valid and the timestamp is within tolerance.
     */
    public static function verify(
        string $rawBody,
        string $timestamp,
        string $deliveryId,
        string $secret,
        ?string $providedSignature
    ): bool {
        if ($providedSignature === null || $providedSignature === '' || $secret === '') {
            return false;
        }

        if (!self::withinTolerance($timestamp)) {
            return false;
        }

        $expected = self::sign($rawBody, $timestamp, $deliveryId, $secret);

        return hash_equals($expected, $providedSignature);
    }

    /**
     * Verify a legacy static-secret webhook delivery.
     *
     * @deprecated Retained only because CoinPay still accepts this path for senders that
     * have not adopted signature verification. Prefer verify() for new integrations.
     *
     * @param string $secret Your CoinPay webhook secret.
     * @param string|null $providedSecret The value of the `SECRET` header on the incoming request.
     */
    public static function verifyLegacy(string $secret, ?string $providedSecret): bool
    {
        if ($providedSecret === null || $providedSecret === '' || $secret === '') {
            return false;
        }

        return hash_equals($secret, $providedSecret);
    }

    /**
     * Build the versioned signature header value ("v1=<hex-hmac-sha256>") for a payload.
     * Exposed mainly for testing; merchants verifying inbound webhooks should use verify().
     */
    public static function sign(string $rawBody, string $timestamp, string $deliveryId, string $secret): string
    {
        $digest = hash_hmac(self::ALGORITHM, self::baseString($rawBody, $timestamp, $deliveryId), $secret);

        return self::VERSION . '=' . $digest;
    }

    /**
     * Whether a timestamp sits inside the accepted +/-300 second window.
     */
    public static function withinTolerance(?string $timestamp, ?int $now = null): bool
    {
        if ($timestamp === null || $timestamp === '' || !ctype_digit($timestamp)) {
            return false;
        }

        $now = $now ?? time();

        return abs($now - (int) $timestamp) <= self::TOLERANCE_SECONDS;
    }

    private static function baseString(string $rawBody, string $timestamp, string $deliveryId): string
    {
        return $timestamp . '.' . $deliveryId . '.' . $rawBody;
    }
}
