<?php

namespace Coinpay\Finance;

use Coinpay\Finance\Exceptions\CoinPayException;

class CoinPayGateway
{
    protected static $PREFIX = 'https://platform.coinpay.finance/api/v1/coin-pay';

    protected $coinPayApiKey = '';

    /** @var int Connection timeout in seconds. */
    protected $connectTimeoutSeconds = 10;

    /** @var int Total request timeout in seconds. */
    protected $timeoutSeconds = 30;

    public function __construct(string $coinPayApiKey, int $connectTimeoutSeconds = 10, int $timeoutSeconds = 30)
    {
        $this->coinPayApiKey = $coinPayApiKey;
        $this->connectTimeoutSeconds = $connectTimeoutSeconds;
        $this->timeoutSeconds = $timeoutSeconds;
    }

    /**
     * Create a new payment request with the CoinPay API.
     *
     * @param float $amount The amount to be paid (in Dollar - $).
     * @param string $callbackUrl The URL the user will be redirected to after payment.
     * @param string $client_ref_id A unique reference ID for tracking the transaction.
     * @param string|null $payer_identity The identity of the payer (email or phone number).
     * @param string|null $name Full name of the payer.
     * @param string|null $description Description of the payment (e.g. "Payment for order #123").
     * @param string|null $national_code National identification code of the payer.
     *
     * @return CoinPayPaymentResponse The response from the CoinPay API, including a payment URL.
     *
     * @throws CoinPayException If the request fails (network failure) or the API returns an error.
     */
    public function createPayment(
        float $amount,
        string $callbackUrl,
        string $client_ref_id,
        ?string $payer_identity = null,
        ?string $name = null,
        ?string $description = null,
        ?string $national_code = null
    ): CoinPayPaymentResponse {
        $data = [
            'amount' => $amount,
            'redirect_url' => $callbackUrl,
            'client_ref_id' => $client_ref_id,
        ];

        if (!empty($payer_identity)) {
            $data['payer_identity'] = $payer_identity;
        }
        if (!empty($name)) {
            $data['name'] = $name;
        }
        if (!empty($description)) {
            $data['description'] = $description;
        }
        if (!empty($national_code)) {
            $data['national_code'] = $national_code;
        }

        [$httpCode, $responseBody] = $this->send('POST', self::$PREFIX . '/payment', $data);

        if ($httpCode === 200 && is_array($responseBody) && !empty($responseBody['status']) && !empty($responseBody['url'])) {
            return new CoinPayPaymentResponse(
                $responseBody['url'],
                (string) ($responseBody['transaction_id'] ?? ''),
                (bool) $responseBody['status']
            );
        }

        $message = is_array($responseBody) ? ($responseBody['message'] ?? 'Payment request failed') : 'Payment request failed';
        throw new CoinPayException($message, $httpCode, $responseBody);
    }

    /**
     * Check the status of an existing CoinPay transaction.
     *
     * NOTE: unlike createPayment(), this hits the bare base URL (no `/payment` or other path
     * segment) with `transaction_id` as a query parameter. That is unusual for a REST API, but
     * it mirrors what the sibling Laravel SDK's checkStatus() does, and there is currently no
     * independent way to confirm the "correct" endpoint against official docs. Worth confirming
     * with the CoinPay API team; flagged here rather than silently changed.
     *
     * @param string $transaction_id The transaction ID to check.
     *
     * @return CoinPayPaymentStatus The status, amount, transaction ID, reason, hash, and network.
     *
     * @throws CoinPayException If the request fails (network failure) or the API returns an error.
     */
    public function checkStatus(string $transaction_id): CoinPayPaymentStatus
    {
        $url = self::$PREFIX . '?' . http_build_query(['transaction_id' => $transaction_id]);

        [$httpCode, $responseBody] = $this->send('GET', $url);

        if (
            $httpCode === 200
            && is_array($responseBody)
            && !empty($responseBody['status'])
            && isset($responseBody['amount'], $responseBody['transaction_id'])
        ) {
            return new CoinPayPaymentStatus(
                (string) $responseBody['status'],
                (string) $responseBody['amount'],
                (string) $responseBody['transaction_id'],
                (string) ($responseBody['reason'] ?? ''),
                (string) ($responseBody['transaction_hash'] ?? ''),
                (string) ($responseBody['network'] ?? '')
            );
        }

        $message = is_array($responseBody) ? ($responseBody['message'] ?? 'Check payment status failed') : 'Check payment status failed';
        throw new CoinPayException($message, $httpCode, $responseBody);
    }

    /**
     * Perform the HTTP request against the CoinPay API.
     *
     * @param string $method 'GET' or 'POST'.
     * @param string $url Full request URL.
     * @param array|null $data Request body for POST requests.
     *
     * @return array{0: int, 1: array|string|null} [$httpCode, $decodedOrRawBody]
     *
     * @throws CoinPayException On a transport-level (curl) failure.
     */
    private function send(string $method, string $url, ?array $data = null): array
    {
        $ch = curl_init();

        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $this->connectTimeoutSeconds);
        curl_setopt($ch, CURLOPT_TIMEOUT, $this->timeoutSeconds);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: ' . $this->coinPayApiKey,
            'Content-Type: application/json',
            'Accept: application/json',
        ]);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        }

        $response = curl_exec($ch);

        if ($response === false) {
            $error = curl_error($ch);
            $errno = curl_errno($ch);
            curl_close($ch);
            throw new CoinPayException('Curl error: ' . $error, 0, null, $errno);
        }

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $decoded = json_decode($response, true);
        $responseBody = json_last_error() === JSON_ERROR_NONE ? $decoded : $response;

        return [$httpCode, $responseBody];
    }
}
