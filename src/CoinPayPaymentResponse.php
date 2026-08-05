<?php

namespace Coinpay\Finance;

/**
 * The result of a CoinPayGateway::createPayment() call.
 */
class CoinPayPaymentResponse
{
    public string $url;
    public string $transactionId;
    public bool $status;

    public function __construct(string $url, string $transactionId, bool $status = true)
    {
        $this->url = $url;
        $this->transactionId = $transactionId;
        $this->status = $status;
    }
}
