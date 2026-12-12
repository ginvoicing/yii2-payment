<?php

namespace yii\payment\dto;

/**
 * An order opened with a provider and saved in the records table.
 */
final readonly class Order
{
    /**
     * @param string $provider The name the provider is registered under in the component's `providers` map.
     * @param string $orderRef The provider's order id (Razorpay `order_...`; for manual orders a generated id).
     * @param int $amount Amount in the smallest currency unit.
     * @param string $currency Three letter ISO code.
     * @param array<string,mixed> $checkout Public values the browser needs to open the checkout (Razorpay: key, order id).
     *                                      Never contains a secret.
     * @param array<string,mixed> $raw The provider's raw response.
     */
    public function __construct(
        public string $provider,
        public string $orderRef,
        public int $amount,
        public string $currency,
        public array $checkout = [],
        public array $raw = [],
    ) {
    }

    /**
     * The same order stamped with the name the provider is registered under (providers do not know their own name).
     */
    public function withProvider(string $provider): self
    {
        return new self($provider, $this->orderRef, $this->amount, $this->currency, $this->checkout, $this->raw);
    }
}
