# yii2-payment

A pluggable payment component for Yii2. One small, idempotent API over many payment providers:

- **Online gateways** (Razorpay today): open an order, let the customer pay, then confirm the payment from the
  browser return and/or the gateway's **webhook**. The same payment is never applied twice, whichever arrives first.
- **Offline payments** (UPI to a handle, bank transfer, cash, cheque): a person checks the proof and records it. The same
  proof (UPI transaction id, bank UTR) can never be recorded for two orders.
- **Your own provider**: implement the interfaces you need. A provider only implements what its gateway supports.

It is generic on purpose. It knows about orders, payments and amounts, never about your customers, plans or taxes: you
keep that context in your own tables and link it to the order reference this component gives you.

Requires PHP 8.3+, Yii 2.0.55+ and a SQL database (SQLite, MySQL or MariaDB).

## Install

```bash
composer require ginvoicing/yii2-payment
```

## Configure

Register the component and its migration namespace.

```php
// common/config/main.php
'components' => [
    'payment' => [
        'class' => \yii\payment\Gateway::class,

        // Append-only audit log of every processed payment and every webhook, rejected ones included. Optional.
        'logging' => ['connection' => 'db', 'tableName' => '{{%payment_logger}}'],

        // One row per order. Required for orders, verification, webhooks and offline payments.
        'records' => ['connection' => 'db', 'tableName' => '{{%payment_records}}'],

        'providers' => [
            'razorpay' => [
                'class' => \yii\payment\provider\RazorPay::class,
                'countries' => ['IN'],             // optional: offer it only in these countries (ISO 3166-1 alpha-2)
                // 'currencies' => ['INR', 'USD'], // optional: replaces the provider's default list (Razorpay: INR)
                'apiKey' => getenv('RAZORPAY_KEY_ID'),
                'apiSecret' => getenv('RAZORPAY_KEY_SECRET'),
                // Set in the Razorpay dashboard (Webhooks). It is NOT the API secret.
                'webhookSecret' => getenv('RAZORPAY_WEBHOOK_SECRET'),
            ],
            'manual' => ['class' => \yii\payment\provider\Manual::class], // needs no keys
        ],
    ],
],
```

```php
// console/config/main.php
'controllerMap' => [
    'migrate' => [
        'class' => \yii\console\controllers\MigrateController::class,
        'migrationNamespaces' => ['yii\payment\migrations'],
    ],
],
```

```bash
./yii migrate
```

The migration creates the `logging` and `records` tables under the names you configured. Both need their setting to be
present when the migration runs.

Keep secrets in the environment or a secrets manager, never in the repository.

## Which providers to offer

Each provider can be limited to countries and currencies:

| Setting | Meaning |
|---|---|
| `countries` | ISO 3166-1 alpha-2 codes the provider may be offered in. Omitted: everywhere. |
| `currencies` | ISO 4217 codes the provider may be used with. Omitted: the provider's own default (Razorpay: `INR`; `manual`: any). Set it to override the default for your account, for example when international payments are enabled on your Razorpay account. |

```php
// Online gateways to show a customer whose organisation is in India, in configuration order (first = default):
$names = Yii::$app->payment->availableProviders('IN', \yii\payment\ReturnVerifierInterface::class);

// Everything that can open an order for India and INR, offline providers included:
$all = Yii::$app->payment->availableProviders('IN', currency: 'INR');
```

`createOrder()` refuses a provider that is not available for the order's currency, and, when `OrderRequest::$country`
is given, for that country (`ProviderNotAvailable`). Verification, webhooks and offline recording are never refused by
country or currency: the money has already moved.

## Amounts

Every amount is an **integer in the smallest currency unit** (paise, cents). `₹5,171.00` is `517100`. Currency is a
three-letter upper-case code.

## Online payment (Razorpay)

### 1. Open the order (server)

```php
use yii\payment\dto\OrderRequest;

$order = Yii::$app->payment->createOrder('razorpay', new OrderRequest(
    amount: 517100,
    currency: 'INR',
    receipt: 'inv-1001',                       // sent to the gateway
    notes: ['customer' => '42'],               // sent to the gateway, returned in its events
    meta: ['plan' => 'premium', 'term' => 12], // kept locally in the record, never sent
));

// Give the browser only this. It holds no secret.
return $order->checkout; // ['key' => 'rzp_...', 'order_id' => 'order_...', 'amount' => 517100, 'currency' => 'INR']
```

Decide the amount on the server from your own price list. Never take it from the browser.

### 2. The customer pays (browser)

Open Razorpay Checkout with `order_id` and `key`, and post the three values it returns
(`razorpay_order_id`, `razorpay_payment_id`, `razorpay_signature`) to your server.

### 3a. Confirm the browser return (server)

```php
use yii\payment\enum\Status;
use yii\payment\exceptions\BadRequest;

try {
    $response = Yii::$app->payment->verifyReturn('razorpay', $_POST);
} catch (BadRequest $e) {
    // InvalidSignature, UnknownOrder, PaymentMismatch ... : do not apply anything.
}

if ($response->getStatus() === Status::SUCCESS->value && !$response->isReplay()) {
    // First time this payment is seen: apply your business effect once (upgrade, ship, ...).
}
// Status::PENDING: the gateway has not captured yet; wait for the webhook.
```

`verifyReturn` checks the signature, fetches the real payment from Razorpay, requires it to be **captured**, and
requires its amount and currency to equal the saved order. It never trusts the browser's numbers.

### 3b. Receive the webhook (server)

Create the webhook in the Razorpay dashboard (separate for test and live mode) with an HTTPS URL, a secret, and the
events `order.paid`, `payment.failed` (and optionally `payment.captured`, `refund.processed`).

```php
use yii\payment\enum\Outcome;
use yii\payment\exceptions\BadRequest;

public function actionRazorpayWebhook()
{
    try {
        $event = Yii::$app->payment->handleWebhook(
            'razorpay',
            file_get_contents('php://input'),   // the RAW body: never decode and re-encode it
            Yii::$app->request->headers->toArray()
        );
    } catch (BadRequest $e) {                    // bad signature or body
        Yii::$app->response->statusCode = 400;
        return '';
    }

    if ($event->outcome === Outcome::APPLIED && $event->type === \yii\payment\enum\EventType::PAID) {
        // Apply your business effect once.
    }
    return '';                                   // 200 for every other outcome
}
```

- Answer **2xx within 5 seconds** for everything that is not a bad request; Razorpay retries other answers for 24 hours
  and then disables the webhook.
- Events arrive **at least once and in any order**. A repeated event gives `Outcome::REPLAY`; a `failed` after a `paid`
  gives `Outcome::IGNORED` and changes nothing.
- Razorpay cannot reach `localhost`. Test the handler with signed fixtures (see the tests) and one real test-mode
  payment on a public staging URL.

`Outcome`: `APPLIED` (changed now: act), `REPLAY` (already done), `IGNORED`, `UNKNOWN_ORDER` (not one of ours),
`MISMATCH` (paid amount or currency differs from the order: investigate, do not apply).

Browser return and webhook can both arrive, in either order: the second one is a replay.

### 3c. Reconcile an order nobody reported (server, scheduled)

A customer can pay and close the page, and a webhook can be missed. Run this for orders that are still open after a
few minutes:

```php
$response = Yii::$app->payment->reconcileOrder('razorpay', $orderRef);
// null: nobody has paid (failed attempts do not close the order)
// PENDING: authorized, not captured yet
// SUCCESS: captured; $response->isReplay() is true when it was already recorded
```

It records a captured payment exactly like `verifyReturn` (same amount and currency check, same once-only rule), so it
is safe to run repeatedly and alongside the browser return and the webhook.

## Offline payment (UPI, bank transfer, cash)

```php
use yii\payment\dto\OfflinePayment;
use yii\payment\dto\OrderRequest;

$order = Yii::$app->payment->createOrder('manual', new OrderRequest(517100, 'INR', meta: ['customer' => 42]));

$response = Yii::$app->payment->recordPayment('manual', new OfflinePayment(
    orderRef: $order->orderRef,
    method: 'upi',                       // free label, at most 30 characters
    reference: 'UPI-9876543210',         // proof: UPI transaction id, bank UTR, cheque number
    amount: 517100,                      // what you really received; may differ from the order
    receivedAt: new DateTimeImmutable('2026-12-12 10:30', new DateTimeZone('Asia/Kolkata')),
    note: 'Checked in the bank statement',
    recordedBy: (string) Yii::$app->user->id,
));

if (!$response->isReplay()) {
    // First time: apply your business effect once.
}
```

A grant that costs the payer nothing (a 100% discount) is recorded with the method `OfflinePayment::METHOD_COMPLIMENTARY`
(`complimentary`) and an amount of `0`: the only payment allowed to be zero, and it must be zero. The order keeps its price,
so the record shows what was waived. It still needs a unique reference.

Saving the same reference for the same order twice is a replay. The same reference for **another** order throws
`DuplicateReference`; a different reference for an order already paid throws `OrderAlreadyPaid`.

## What is stored

`payment_records` (one row per order):

| Column | Meaning |
|---|---|
| `provider`, `order_ref` | Provider name and the gateway's order id (unique together) |
| `payment_ref` | Gateway payment id or offline reference; null until paid (unique per provider) |
| `amount`, `currency` | What the order asked for |
| `paid_amount`, `method`, `paid_at` | What was really received, how, and when (UTC) |
| `status` | `created`, `paid`, `failed`, `refunded` |
| `meta`, `raw` | Your local context (JSON); the last gateway payload |

Every state change is a single guarded `UPDATE`, so two requests racing on the same payment cannot both win.

## Your own provider

Implement the interfaces that match what your gateway can do, and register the class under a name:

| Interface | For |
|---|---|
| `OrderProviderInterface::createOrder()` | gateways that need an order before payment |
| `ReturnVerifierInterface::verifyReturn()` | checking the browser's return |
| `WebhookProviderInterface::parseWebhook()` | verifying a webhook and mapping it to a `PaymentEvent` |
| `ReconcilerInterface::reconcileOrder()` | asking the gateway whether an order was paid |
| `OfflineProviderInterface::recordPayment()` | money recorded by a person |
| `ProviderInterface::process()` | legacy "fetch a payment by id" |
| `AvailabilityInterface` | countries and currencies it may be offered for (implemented by `Base`) |

Extend `yii\payment\provider\Base` for the credential settings, the `countries` and `currencies` settings and header
helpers; override `defaultCurrencies()` to give your gateway its own default list. Map the gateway's event names onto
`EventType` (`PAID`, `FAILED`, `REFUNDED`, `IGNORED`), verify signatures yourself with `hash_hmac` and `hash_equals`, and
throw `InvalidSignature` for a bad one.

## Per-call credentials

For a merchant account that is not in the configuration (for example one account per customer), pass credentials per
call; they are never stored:

```php
Yii::$app->payment->createOrder('razorpay', $request, ['apiKey' => $key, 'apiSecret' => $secret]);
Yii::$app->payment->handleWebhook('razorpay', $body, $headers, ['webhookSecret' => $secret]);
```

## Legacy: `process()`

`Yii::$app->payment->process('razorpay', $paymentId)` still fetches a payment by id and returns a `Response`. It does not
check a signature or an amount; use `verifyReturn()` for new code.

## Tests

The suite is offline: the Razorpay API is replaced by a fake, so it needs no keys and no network. SQLite is the default.

```bash
composer install
vendor/bin/codecept build
vendor/bin/codecept run unit
```

To run the same tests on MySQL or MariaDB, point the suite at an empty database:

```bash
PAYMENT_TEST_DSN='mysql:host=127.0.0.1;dbname=payment_test' \
PAYMENT_TEST_DB_USER=root PAYMENT_TEST_DB_PASSWORD=secret \
vendor/bin/codecept run unit
```

GitHub Actions runs PHP 8.3 on SQLite and MariaDB, plus the Yii2 coding standard (`vendor/bin/phpcs --standard=Yii2 src`).

## Security notes

- Signatures are compared in constant time with the provider's own secret, never with a global.
- Secrets are never logged, never returned to the browser, and never part of `Order::$checkout`.
- Verify first, then act: apply a business effect only for a new payment (`!$response->isReplay()` or
  `Outcome::APPLIED`).
- Serve the webhook over HTTPS only, and keep its secret different from the API secret.

## License

MIT
