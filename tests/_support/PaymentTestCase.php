<?php

namespace yii\payment\tests;

use Codeception\Test\Unit;
use yii\payment\dto\Order;
use yii\payment\dto\OrderRequest;
use yii\payment\Gateway;

/**
 * Base of the unit tests: a migrated, empty database and a fake Razorpay for every test.
 */
abstract class PaymentTestCase extends Unit
{
    protected const API_SECRET = 'dummy_api_secret';
    protected const WEBHOOK_SECRET = 'dummy_webhook_secret';

    protected FakeRazorpayClient $razorpay;

    /** @var bool Migrations run once per process; every test only empties the tables. */
    private static bool $migrated = false;

    protected function _before(): void
    {
        parent::_before();
        if (!self::$migrated) {
            \Yii::$app->runAction('migrate/up', ['interactive' => 0]);
            self::$migrated = true;
        }
        \Yii::$app->db->createCommand()->delete('ginni_payment_records')->execute();
        \Yii::$app->db->createCommand()->delete('ginni_payment_logs')->execute();

        $this->razorpay = new FakeRazorpayClient();
        $this->gateway()->providers['razorpay']['client'] = $this->razorpay;
    }

    protected function gateway(): Gateway
    {
        return \Yii::$app->payment;
    }

    /**
     * Opens an order the way an application does and returns it.
     */
    protected function openOrder(int $amount = 517100, string $currency = 'INR', array $meta = []): Order
    {
        return $this->gateway()->createOrder('razorpay', new OrderRequest($amount, $currency, 'rcpt_1', ['organization' => '3943'], $meta));
    }

    /**
     * What Razorpay's checkout hands back to the browser, correctly signed.
     *
     * @return array<string,string>
     */
    protected function returnPayload(string $orderId, string $paymentId, ?string $secret = null): array
    {
        return [
            'razorpay_order_id' => $orderId,
            'razorpay_payment_id' => $paymentId,
            'razorpay_signature' => hash_hmac('sha256', $orderId . '|' . $paymentId, $secret ?? self::API_SECRET),
        ];
    }

    /**
     * Registers a payment on the fake Razorpay.
     */
    protected function addPayment(string $paymentId, string $orderId, string $status = 'captured', int $amount = 517100, string $currency = 'INR'): void
    {
        $this->razorpay->addPayment($paymentId, [
            'order_id' => $orderId,
            'status' => $status,
            'amount' => $amount,
            'currency' => $currency,
            'method' => 'upi',
            'contact' => '+919999999999',
            'email' => 'buyer@example.com',
            'error_description' => $status === 'failed' ? 'Payment declined by the bank.' : null,
        ]);
    }

    /**
     * A signed Razorpay webhook request.
     *
     * @param array<string,mixed> $payload The `payload` part of the event.
     * @return array{0:string,1:array<string,string>} Raw body and headers.
     */
    protected function webhook(string $event, array $payload, string $eventId = 'evt_1', ?string $secret = null): array
    {
        $body = json_encode(['entity' => 'event', 'event' => $event, 'payload' => $payload]);
        return [$body, [
            'X-Razorpay-Signature' => hash_hmac('sha256', $body, $secret ?? self::WEBHOOK_SECRET),
            'X-Razorpay-Event-Id' => $eventId,
        ]];
    }

    /**
     * @return array<string,mixed> A Razorpay payment entity inside an event payload.
     */
    protected function paymentEntity(string $paymentId, string $orderId, int $amount = 517100, string $currency = 'INR', string $status = 'captured'): array
    {
        return ['payment' => ['entity' => [
            'id' => $paymentId,
            'order_id' => $orderId,
            'amount' => $amount,
            'currency' => $currency,
            'status' => $status,
            'method' => 'upi',
        ]]];
    }
}
