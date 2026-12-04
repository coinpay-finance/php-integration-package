# CoinPay PHP SDK

Framework-independent, server-side PHP client for the CoinPay merchant API.

## Install

```sh
composer require coinpay/php-integration
```

Requires PHP 7.4+ with cURL and JSON. Keep the store API key on your server.

## Invoices

```php
use Coinpay\Finance\CoinPayClient;

$client = new CoinPayClient(getenv('COINPAY_API_BASE_URL'), getenv('COINPAY_API_KEY'));
$invoice = $client->createInvoice([
    'order_id' => 'order-123',
    'asset' => 'BTC',
    'amount' => '0.00000001',
], 'order-123-idempotency');

$current = $client->getInvoice($invoice['id']);
$assets = $client->listAssets();
```

`COINPAY_API_BASE_URL` is the API origin, such as `https://api.coinpay.finance`. The client sends `Authorization: Bearer <key>`. Amounts must be decimal strings. For fiat pricing, use `price_currency` and `price_amount`; optionally include `asset` or let the payer choose. Use a distinct, stable idempotency key for each order. API errors throw `CoinPayException`, with the HTTP status and parsed RFC 9457 problem available from its accessors.

## Webhooks

```php
use Coinpay\Finance\CoinPayWebhookVerifier;

$rawBody = file_get_contents('php://input');
$valid = CoinPayWebhookVerifier::verify(
    $rawBody,
    $_SERVER['HTTP_COINPAY_SIGNATURE'] ?? '',
    getenv('COINPAY_WEBHOOK_SECRET')
);
```

Verify the exact raw body before decoding it. Deduplicate `CoinPay-Delivery` in durable storage and update the order only after a confirmed event. The verifier checks the HMAC-SHA256 signature and a five-minute timestamp window.

## Tests

Run `composer install` and `composer test`. The API contract is maintained in the CoinPay backend at `contracts/openapi.yaml`.
