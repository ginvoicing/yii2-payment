<?php

namespace yii\payment\provider\razorpay;

use Razorpay\Api\Api;

/**
 * {@see ApiClient} over the official Razorpay SDK.
 *
 * The SDK keeps the key and secret in static properties, so a new `Api` is built for every call: the call always uses
 * this client's own credentials even when another client (for example an organisation's own keys) ran in between.
 */
final class SdkApiClient implements ApiClient
{
    public function __construct(private readonly string $apiKey, private readonly string $apiSecret)
    {
    }

    /** {@inheritdoc} */
    public function createOrder(array $payload): array
    {
        return (new Api($this->apiKey, $this->apiSecret))->order->create($payload)->toArray();
    }

    /** {@inheritdoc} */
    public function fetchPayment(string $paymentId): array
    {
        return (new Api($this->apiKey, $this->apiSecret))->payment->fetch($paymentId)->toArray();
    }

    /** {@inheritdoc} */
    public function fetchOrderPayments(string $orderId): array
    {
        return (new Api($this->apiKey, $this->apiSecret))->order->fetch($orderId)->payments()->toArray()['items'] ?? [];
    }
}
