<?php

namespace yii\payment\provider\razorpay;

/**
 * The Razorpay API calls the provider needs. A seam: production uses {@see SdkApiClient}, tests use a fake, so
 * no test ever reaches the network.
 */
interface ApiClient
{
    /**
     * @param array<string,mixed> $payload amount, currency, receipt, notes, payment_capture
     * @return array<string,mixed> The created order (id, amount, currency, status, receipt ...).
     */
    public function createOrder(array $payload): array;

    /**
     * @return array<string,mixed> The payment (id, order_id, status, amount, currency, method, contact ...).
     */
    public function fetchPayment(string $paymentId): array;

    /**
     * @return array<int,array<string,mixed>> Every payment attempt made against the order, each as {@see fetchPayment()}
     *                                        returns it.
     */
    public function fetchOrderPayments(string $orderId): array;
}
