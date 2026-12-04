<?php

namespace Coinpay\Finance;

/** Verifies CoinPay-Signature over the exact raw webhook body. */
class CoinPayWebhookVerifier
{
    public const TOLERANCE_SECONDS = 300;

    public static function verify(string $rawBody, string $header, string $secret, ?int $now = null): bool
    {
        if (strlen($secret) < 32) {
            return false;
        }
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            $fields = explode('=', trim($part), 2);
            if (count($fields) !== 2) {
                return false;
            }
            if ($fields[0] === 't') {
                $timestamp = $fields[1];
            } elseif ($fields[0] === 'v1') {
                $signatures[] = $fields[1];
            }
        }
        if ($timestamp === null || !ctype_digit($timestamp) || !$signatures) {
            return false;
        }
        $age = ($now ?? time()) - (int) $timestamp;
        if ($age > self::TOLERANCE_SECONDS || $age < -self::TOLERANCE_SECONDS) {
            return false;
        }
        $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }
        return false;
    }
}
