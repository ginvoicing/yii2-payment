<?php

namespace yii\payment;

/**
 * Where and in which currencies a provider may be offered. {@see Gateway::availableProviders()} and
 * {@see Gateway::createOrder()} use it; a provider that does not implement it is offered everywhere.
 */
interface AvailabilityInterface
{
    /**
     * @param string $country ISO 3166-1 alpha-2 code, any case.
     */
    public function supportsCountry(string $country): bool;

    /**
     * @param string $currency ISO 4217 code, any case.
     */
    public function supportsCurrency(string $currency): bool;
}
