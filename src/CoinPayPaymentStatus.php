<?php

namespace Coinpay\Finance;

/**
 * The result of a CoinPayGateway::checkStatus() call.
 */
class CoinPayPaymentStatus
{
    public string $status;
    public string $amount;
    public string $transactionId;
    public string $reason;
    public string $transactionHash;
    public string $network;

    public function __construct(
        string $status,
        string $amount,
        string $transactionId,
        string $reason,
        string $transactionHash,
        string $network
    ) {
        $this->status = $status;
        $this->amount = $amount;
        $this->transactionId = $transactionId;
        $this->reason = $reason;
        $this->transactionHash = $transactionHash;
        $this->network = $network;
    }
}
