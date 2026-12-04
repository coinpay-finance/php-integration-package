<?php

namespace Coinpay\Finance\Tests;

use Coinpay\Finance\CoinPayClient;
use PHPUnit\Framework\TestCase;

class CoinPayClientTest extends TestCase
{
    public function testInvoiceContractAndExactAmounts(): void
    {
        $client = new class('https://api.coinpay.finance', 'cp_test_example') extends CoinPayClient {
            public array $calls = [];

            protected function request(string $method, string $path, ?array $body = null, string $idempotencyKey = ''): array
            {
                $this->calls[] = [$method, $path, $body, $idempotencyKey];
                return $path === '/v1/assets'
                    ? ['data' => [['code' => 'BTC', 'decimals' => 8]]]
                    : ['id' => 'inv_12345678901234567890', 'amount' => '0.00000001'];
            }
        };
        $invoice = $client->createInvoice(['order_id' => 'order-1', 'asset' => 'BTC', 'amount' => '0.00000001'], 'order-12345678');
        self::assertSame('0.00000001', $invoice['amount']);
        self::assertSame(['POST', '/v1/invoices', ['order_id' => 'order-1', 'asset' => 'BTC', 'amount' => '0.00000001'], 'order-12345678'], $client->calls[0]);
        $client->getInvoice('inv_12345678901234567890');
        self::assertSame('/v1/invoices/inv_12345678901234567890', $client->calls[1][1]);
        self::assertSame('BTC', $client->listAssets()[0]['code']);
    }

    public function testRejectsFloatMoney(): void
    {
        $client = new CoinPayClient('https://api.coinpay.finance', 'cp_test_example');
        $this->expectException(\InvalidArgumentException::class);
        $client->createInvoice(['order_id' => 'order-1', 'amount' => 0.1], 'order-12345678');
    }
}
