<?php

namespace Coinpay\Finance;

use Coinpay\Finance\Exceptions\CoinPayException;

/** Server-side client for the CoinPay merchant invoice API. */
class CoinPayClient
{
    private string $baseUrl;
    private string $apiKey;

    public function __construct(string $baseUrl, string $apiKey)
    {
        $parts = parse_url($baseUrl);
        if ($parts === false || empty($parts['host']) || !in_array($parts['scheme'] ?? '', ['https', 'http'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new \InvalidArgumentException('Invalid CoinPay API base URL');
        }
        if ($parts['scheme'] !== 'https' && !in_array($parts['host'], ['localhost', '127.0.0.1'], true)) {
            throw new \InvalidArgumentException('HTTPS required outside localhost');
        }
        if (trim($apiKey) === '') {
            throw new \InvalidArgumentException('CoinPay API key required');
        }
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->apiKey = $apiKey;
    }

    /** @return array<string, mixed> Invoice with decimal-string amounts. */
    public function createInvoice(array $invoice, string $idempotencyKey): array
    {
        if (empty($invoice['order_id']) || strlen($idempotencyKey) < 8 || strlen($idempotencyKey) > 128) {
            throw new \InvalidArgumentException('Order ID and 8-128 character idempotency key required');
        }
        foreach (['amount', 'price_amount'] as $field) {
            if (isset($invoice[$field]) && (!is_string($invoice[$field]) || !preg_match('/^(0|[1-9][0-9]*)(\.[0-9]+)?$/', $invoice[$field]))) {
                throw new \InvalidArgumentException($field . ' must be a decimal string');
            }
        }
        return $this->request('POST', '/v1/invoices', $invoice, $idempotencyKey);
    }

    /** @return array<string, mixed> */
    public function getInvoice(string $invoiceId): array
    {
        if (!preg_match('/^inv_[A-Za-z0-9]{20,40}$/', $invoiceId)) {
            throw new \InvalidArgumentException('Invalid invoice ID');
        }
        return $this->request('GET', '/v1/invoices/' . $invoiceId);
    }

    /** @return array<int, array<string, mixed>> */
    public function listAssets(): array
    {
        $result = $this->request('GET', '/v1/assets');
        return $result['data'] ?? [];
    }

    /** @return array<string, mixed> */
    protected function request(string $method, string $path, ?array $body = null, string $idempotencyKey = ''): array
    {
        $ch = curl_init($this->baseUrl . $path);
        if ($ch === false) {
            throw new CoinPayException('Could not create HTTP request');
        }
        $headers = ['Authorization: Bearer ' . $this->apiKey, 'Accept: application/json'];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        if ($idempotencyKey !== '') {
            $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
        }
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $errno = curl_errno($ch);
        curl_close($ch);
        if ($raw === false) {
            throw new CoinPayException('CoinPay request failed', 0, null, $errno);
        }
        $data = json_decode($raw, true);
        if ($status < 200 || $status >= 300) {
            $message = is_array($data) ? (string) ($data['detail'] ?? $data['title'] ?? 'CoinPay request failed') : 'CoinPay request failed';
            throw new CoinPayException($message, $status, $data ?? $raw);
        }
        if (!is_array($data)) {
            throw new CoinPayException('Invalid CoinPay response', $status, $raw);
        }
        return $data;
    }
}
