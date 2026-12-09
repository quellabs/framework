# Canvas Payments

Payment router for the Canvas framework. Discovers installed payment provider packages automatically via composer metadata and routes payment operations to the correct provider.

## Installation

```bash
composer require quellabs/canvas-payments
```

## How it works

`PaymentRouter` scans installed packages for composer metadata declaring a `provider` class under the `payments` discovery key. Any package that declares one and implements `PaymentProviderInterface` is registered automatically — no manual configuration required.

The provider class must implement a static `getMetadata()` method returning a `modules` array. Each entry becomes a routable module identifier.

```json
"extra": {
    "discover": {
        "canvas": {
            "controller": "Quellabs\\Payments\\Mollie\\MollieController"
        },
        "payments": {
            "provider": "Quellabs\\Payments\\Mollie\\Driver",
            "config": "config/mollie.php"
        }
    }
}
```

At runtime, `PaymentRouter` uses the `paymentModule` field on the request to route calls to the correct provider.

## Configuration

After `composer install`, the package publishes a default config file to `config/mollie.php` via a `post-autoload-dump` script. Edit this file to set your API key, webhook URL, redirect URL, and cancel URL.

## Usage

Inject `PaymentRouter` via Canvas DI:

```php
use Quellabs\Payments\PaymentRouter;
use Quellabs\Payments\Contracts\PaymentRequest;
use Quellabs\Payments\Contracts\RefundRequest;

class CheckoutService {
    public function __construct(private PaymentRouter $router) {}

    public function pay(): string {
        $response = $this->router->initiate(new PaymentRequest(
            paymentModule: 'mollie_ideal',
            amount:        999,   // in minor units — €9.99
            currency:      'EUR',
            description:   'Order #12345',
        ));

        if (!$response->success) {
            throw new \RuntimeException($response->errorMessage);
        }

        return $response->redirectUrl;
    }
}
```

## Available methods

| Method                              | Description                                                        |
|-------------------------------------|--------------------------------------------------------------------|
| `initiate(PaymentRequest)`                          | Start a payment session, returns redirect URL and transaction ID   |
| `refund(RefundRequest)`                             | Issue a refund for a completed payment                             |
| `chargeRecurring(RecurringChargeRequest)`           | Charge an existing mandate off-session                             |
| `getPaymentOptions(string $module)`                 | Fetch available issuers or options for a payment module            |
| `exchange(string $driver, string $transactionId)`   | Fetch current payment state from the named provider (call from webhook handler) |
| `getRefunds(string $driver, string $transactionId)` | Returns all refunds for a given transaction from the named provider |
| `getMandates(string $driver, string $customerReference)` | Returns all mandates registered for a customer with the named provider |
| `revokeMandate(string $driver, string $customerReference, string $mandateId)` | Revoke a mandate, preventing further recurring charges |
| `getRegisteredModules()`                            | Returns all discovered module identifiers                          |
| `createProvider(string $driver, array $config)`     | Returns a new provider instance for one account (see below)        |

## Several accounts with one provider

The router's methods use one shared instance per provider, configured from its config file. When an application holds several accounts with the same provider (for example one Mollie API key per customer), create an instance per account. The given settings overlay the config file, so the file still supplies everything the account doesn't, such as the webhook and redirect URLs:

```php
$mollie = $this->router->createProvider('mollie', [
    'api_key'   => $account->getMollieApiKey(),
    'test_mode' => false
]);

$page = $mollie->listSettlements();
```

Each call returns a new instance; the shared instance is not changed. Incoming webhooks and return URLs still go through the provider's controller, which uses the config file.

## Requirements

- PHP 8.2+
- Quellabs Canvas framework

## License

MIT