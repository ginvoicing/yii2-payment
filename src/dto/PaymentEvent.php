<?php

namespace yii\payment\dto;

use yii\payment\enum\EventType;
use yii\payment\enum\Outcome;

/**
 * A verified webhook event in gateway-neutral form.
 */
final readonly class PaymentEvent
{
    /**
     * @param string $provider The name the provider is registered under.
     * @param EventType $type What the event means.
     * @param string|null $eventId The gateway's unique event id, when it sends one (Razorpay `x-razorpay-event-id`).
     * @param string $eventName The gateway's own event name, for example `order.paid`.
     * @param string|null $paymentId Gateway payment id.
     * @param string|null $orderId Gateway order id.
     * @param int $amount Amount in the smallest currency unit (0 when the event has none).
     * @param string|null $currency Three letter code.
     * @param string|null $method Payment method as the gateway names it (`upi`, `card` ...).
     * @param array<string,mixed> $raw The decoded payload.
     * @param Outcome|null $outcome Set by the gateway component after it has applied the event; null before.
     */
    public function __construct(
        public string $provider,
        public EventType $type,
        public ?string $eventId,
        public string $eventName,
        public ?string $paymentId,
        public ?string $orderId,
        public int $amount,
        public ?string $currency,
        public ?string $method,
        public array $raw,
        public ?Outcome $outcome = null,
    ) {
    }

    /**
     * The same event with its outcome set.
     */
    public function withOutcome(Outcome $outcome): self
    {
        return new self(
            $this->provider,
            $this->type,
            $this->eventId,
            $this->eventName,
            $this->paymentId,
            $this->orderId,
            $this->amount,
            $this->currency,
            $this->method,
            $this->raw,
            $outcome
        );
    }

    /**
     * The same event stamped with the name the provider is registered under.
     */
    public function withProvider(string $provider): self
    {
        return new self(
            $provider,
            $this->type,
            $this->eventId,
            $this->eventName,
            $this->paymentId,
            $this->orderId,
            $this->amount,
            $this->currency,
            $this->method,
            $this->raw,
            $this->outcome
        );
    }
}
