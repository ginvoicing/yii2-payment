<?php

namespace yii\payment\tests;

use yii\payment\provider\razorpay\ApiClient;

/**
 * Stands in for the Razorpay API in tests: serves the payments a test registers and records every call.
 */
final class FakeRazorpayClient implements ApiClient
{
    /** @var array<int,array<string,mixed>> Payloads received by createOrder, in call order. */
    public array $createdOrders = [];

    /** @var string[] Payment ids asked for, in call order. */
    public array $fetched = [];

    /** @var array<string,array<string,mixed>> Payments by id, registered by the test. */
    private array $payments = [];

    private int $sequence = 0;

    /** {@inheritdoc} */
    public function createOrder(array $payload): array
    {
        $this->createdOrders[] = $payload;
        return $payload + ['id' => 'order_test' . ++$this->sequence, 'status' => 'created'];
    }

    /** {@inheritdoc} */
    public function fetchPayment(string $paymentId): array
    {
        $this->fetched[] = $paymentId;
        return $this->payments[$paymentId] ?? throw new \RuntimeException("Fake Razorpay has no payment $paymentId.");
    }

    /**
     * @param array<string,mixed> $payment Razorpay payment entity fields to serve; id is set from `$paymentId`.
     */
    public function fetchOrderPayments(string $orderId): array
    {
        return array_values(array_filter($this->payments, static fn(array $p): bool => ($p['order_id'] ?? null) === $orderId));
    }

    public function addPayment(string $paymentId, array $payment): void
    {
        $this->payments[$paymentId] = ['id' => $paymentId] + $payment;
    }
}
