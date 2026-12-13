<?php

namespace yii\payment\provider;

use yii\payment\dto\Order;
use yii\payment\dto\OrderRequest;
use yii\payment\dto\PaymentEvent;
use yii\payment\enum\EventType;
use yii\payment\enum\Status;
use yii\payment\exceptions\BadRequest;
use yii\payment\exceptions\InvalidSignature;
use yii\payment\exceptions\InvalidWebhook;
use yii\payment\exceptions\PaymentMismatch;
use yii\payment\OrderProviderInterface;
use yii\payment\ProviderInterface;
use yii\payment\provider\razorpay\ApiClient;
use yii\payment\provider\razorpay\SdkApiClient;
use yii\payment\ReconcilerInterface;
use yii\payment\Response;
use yii\payment\ReturnVerifierInterface;
use yii\payment\WebhookProviderInterface;

/**
 * Razorpay: orders, browser-return verification and webhooks.
 *
 * Signatures are checked here with HMAC-SHA256 and a constant-time comparison, using this provider's own secrets
 * (the SDK reads its secret from a static, which is unsafe when several credentials are used in one request).
 */
class RazorPay extends Base implements
    ProviderInterface,
    OrderProviderInterface,
    ReturnVerifierInterface,
    ReconcilerInterface,
    WebhookProviderInterface
{
    /** @var bool Ask Razorpay to capture the payment as soon as it is authorized (recommended). */
    public bool $autoCapture = true;

    /** @var ApiClient|null Replace the real API (tests). Built from the credentials on first use when null. */
    public ?ApiClient $client = null;

    /**
     * Legacy: fetches a payment by id. `authorized` and `captured` count as success (a captured payment used to be
     * reported as FAILED); new code uses {@see verifyReturn()}, which requires `captured` and checks the signature.
     */
    public function process(string $paymentReference): Response
    {
        $this->requireCredentials();
        $payment = $this->fetchPayment($paymentReference);

        $responseObject = $this->describe($payment);
        $responseObject->setContactEmail(null);
        $status = (string) ($payment['status'] ?? '');
        $responseObject->setStatus(in_array($status, ['authorized', 'captured'], true) ? Status::SUCCESS->value : Status::FAILED->value);

        if (strtoupper($status) === Status::FAILED->value) {
            $error = (string) ($payment['error_description'] ?? 'Payment failed.');
            $responseObject->setError($error);
            throw new BadRequest($error, 0, null, $responseObject);
        }
        return $responseObject;
    }

    public function validate(array $data): bool
    {
        return true;
    }

    /** {@inheritdoc} */
    public function createOrder(OrderRequest $request): Order
    {
        $payload = [
            'amount' => $request->amount,
            'currency' => $request->currency,
            'payment_capture' => $this->autoCapture ? 1 : 0,
        ];
        if ($request->receipt !== null) {
            $payload['receipt'] = $request->receipt;
        }
        if ($request->notes !== []) {
            $payload['notes'] = $request->notes;
        }

        $order = $this->api()->createOrder($payload);

        return new Order(
            '',
            (string) $order['id'],
            (int) $order['amount'],
            (string) $order['currency'],
            [
                'key' => $this->apiKey,
                'order_id' => (string) $order['id'],
                'amount' => (int) $order['amount'],
                'currency' => (string) $order['currency'],
            ],
            $order
        );
    }

    /** {@inheritdoc} */
    public function reconcileOrder(string $orderRef): ?Response
    {
        $pending = null;
        foreach ($this->api()->fetchOrderPayments($orderRef) as $payment) {
            $status = $payment['status'] ?? '';
            if ($status === 'captured') {
                return $this->describe($payment)->setStatus(Status::SUCCESS->value);
            }
            if ($status === 'authorized') {
                $pending ??= $this->describe($payment)->setStatus(Status::PENDING->value);
            }
        }

        return $pending;
    }

    /** {@inheritdoc} */
    public function verifyReturn(array $payload): Response
    {
        $this->requireCredentials();
        foreach (['razorpay_order_id', 'razorpay_payment_id', 'razorpay_signature'] as $key) {
            if (!isset($payload[$key]) || !is_string($payload[$key]) || $payload[$key] === '') {
                throw new InvalidSignature("Field \"$key\" is missing.");
            }
        }

        $expected = hash_hmac('sha256', $payload['razorpay_order_id'] . '|' . $payload['razorpay_payment_id'], (string) $this->apiSecret);
        if (!hash_equals($expected, $payload['razorpay_signature'])) {
            throw new InvalidSignature('Payment signature does not match.');
        }

        $payment = $this->api()->fetchPayment($payload['razorpay_payment_id']);
        if (($payment['order_id'] ?? null) !== $payload['razorpay_order_id']) {
            throw new PaymentMismatch('The payment does not belong to this order.');
        }

        $response = $this->describe($payment);
        switch ($payment['status'] ?? '') {
            case 'captured':
                $response->setStatus(Status::SUCCESS->value);
                break;
            case 'authorized':
            case 'created':
                $response->setStatus(Status::PENDING->value);
                break;
            default:
                $response->setStatus(Status::FAILED->value);
                $response->setError((string) ($payment['error_description'] ?? 'Payment was not completed.'));
        }
        return $response;
    }

    /** {@inheritdoc} */
    public function parseWebhook(string $rawBody, array $headers): PaymentEvent
    {
        $secret = $this->requireWebhookSecret();
        $signature = $this->header($headers, 'X-Razorpay-Signature');
        if ($signature === null || $signature === '') {
            throw new InvalidSignature('Header "X-Razorpay-Signature" is missing.');
        }
        if (!hash_equals(hash_hmac('sha256', $rawBody, $secret), $signature)) {
            throw new InvalidSignature('Webhook signature does not match.');
        }

        $body = json_decode($rawBody, true);
        if (!is_array($body) || !isset($body['event']) || !is_string($body['event'])) {
            throw new InvalidWebhook('The webhook body is not a Razorpay event.');
        }

        $eventName = $body['event'];
        $payment = $body['payload']['payment']['entity'] ?? [];
        $refund = $body['payload']['refund']['entity'] ?? [];

        $type = match ($eventName) {
            'order.paid', 'payment.captured' => EventType::PAID,
            'payment.failed' => EventType::FAILED,
            'refund.processed' => EventType::REFUNDED,
            default => EventType::IGNORED,
        };

        return new PaymentEvent(
            '',
            $type,
            $this->header($headers, 'X-Razorpay-Event-Id'),
            $eventName,
            $refund['payment_id'] ?? $payment['id'] ?? null,
            $payment['order_id'] ?? $body['payload']['order']['entity']['id'] ?? null,
            (int) ($payment['amount'] ?? 0),
            $payment['currency'] ?? null,
            $payment['method'] ?? null,
            $body
        );
    }

    /**
     * A Razorpay account takes INR out of the box. Other currencies need international payments enabled on the account:
     * then list them in the provider's `currencies` setting.
     */
    protected function defaultCurrencies(): ?array
    {
        return ['INR'];
    }

    private function api(): ApiClient
    {
        $this->requireCredentials();
        return $this->client ??= new SdkApiClient((string) $this->apiKey, (string) $this->apiSecret);
    }

    /**
     * @param array<string,mixed> $payment A Razorpay payment entity.
     */
    private function describe(array $payment): Response
    {
        $response = new Response();
        $response->setRaw($payment);
        $response->setPaymentId((string) ($payment['id'] ?? ''));
        $response->setOrderId($payment['order_id'] ?? null);
        $response->setAmount((float) ($payment['amount'] ?? 0));
        $response->setCurrency($payment['currency'] ?? null);
        $response->setContactEmail($payment['email'] ?? null);
        $response->setContactPhone(isset($payment['contact']) ? (string) $payment['contact'] : null);
        $response->setMethod($payment['method'] ?? null);
        $response->setProvider(static::class);
        return $response;
    }

    /**
     * Fetches the payment from the Razorpay API. A seam: tests and subclasses may replace it.
     *
     * @return array<string,mixed> Payment attributes as returned by Razorpay.
     */
    protected function fetchPayment(string $paymentReference): array
    {
        return $this->api()->fetchPayment($paymentReference);
    }
}
