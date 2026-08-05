<?php

namespace Coinpay\Finance\Exceptions;

/**
 * Thrown for any CoinPay API failure: a rejected request (non-2xx / unexpected
 * body) or a transport-level failure (curl error, timeout, DNS failure, etc).
 *
 * Carries the HTTP status code (0 for transport-level failures where no
 * response was ever received) and, where available, the raw decoded response
 * body so a catching merchant can distinguish "the network failed" from
 * "CoinPay rejected the request" and inspect why.
 */
class CoinPayException extends \Exception
{
    protected int $httpStatusCode;

    /** @var array|string|null */
    protected $responseBody;

    protected ?int $curlErrno;

    /**
     * @param string $message Human-readable error message.
     * @param int $httpStatusCode HTTP status code returned by the API, or 0 if no response was received.
     * @param array|string|null $responseBody The decoded (array) or raw (string) response body, if any.
     * @param int|null $curlErrno The curl error number, if this exception represents a transport-level failure.
     */
    public function __construct(string $message, int $httpStatusCode = 0, $responseBody = null, ?int $curlErrno = null)
    {
        parent::__construct($message, $httpStatusCode);

        $this->httpStatusCode = $httpStatusCode;
        $this->responseBody = $responseBody;
        $this->curlErrno = $curlErrno;
    }

    /**
     * The HTTP status code returned by the API, or 0 if the request never received a response
     * (e.g. a network/curl failure — see isNetworkError()).
     */
    public function getHttpStatusCode(): int
    {
        return $this->httpStatusCode;
    }

    /**
     * The response body CoinPay returned, if any. An array when the body was valid JSON,
     * the raw string if it wasn't, or null when no response body is available.
     *
     * @return array|string|null
     */
    public function getResponseBody()
    {
        return $this->responseBody;
    }

    /**
     * True when this exception represents a transport-level failure (connection error,
     * timeout, DNS failure, etc.) rather than an API-level rejection.
     */
    public function isNetworkError(): bool
    {
        return $this->curlErrno !== null;
    }

    /**
     * The curl error number, if this is a network-level failure.
     */
    public function getCurlErrno(): ?int
    {
        return $this->curlErrno;
    }
}
