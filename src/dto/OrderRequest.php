<?php

namespace yii\payment\dto;

use yii\base\InvalidArgumentException;

/**
 * What the caller asks for when it opens an order.
 */
final readonly class OrderRequest
{
    /**
     * @param int $amount Amount in the currency's smallest unit (paise, cents). Must be above zero.
     * @param string $currency Three letter ISO code, upper case.
     * @param string|null $receipt Your own reference, sent to the gateway (Razorpay: at most 40 characters).
     * @param array<string,string> $notes Key/value pairs sent to the gateway and returned in its events.
     * @param array<string,mixed> $meta Local context saved with the record and never sent to the gateway
     *                                  (for example the organisation and plan this order is for).
     * @param string|null $country ISO 3166-1 alpha-2 code of the payer's country, upper case. When given, the provider
     *                             must be available there ({@see \yii\payment\AvailabilityInterface}).
     */
    public function __construct(
        public int $amount,
        public string $currency,
        public ?string $receipt = null,
        public array $notes = [],
        public array $meta = [],
        public ?string $country = null,
    ) {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Order amount must be above zero.');
        }
        if (!preg_match('/^[A-Z]{3}$/', $currency)) {
            throw new InvalidArgumentException('Currency must be a three letter upper case code.');
        }
        if ($country !== null && !preg_match('/^[A-Z]{2}$/', $country)) {
            throw new InvalidArgumentException('Country must be a two letter upper case code.');
        }
    }
}
