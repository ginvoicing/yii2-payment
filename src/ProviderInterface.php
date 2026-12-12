<?php

namespace yii\payment;

/**
 * Original contract: fetch a payment by its id and describe it. Kept for existing callers of
 * {@see Gateway::process()}. New integrations use the capability interfaces below.
 */
interface ProviderInterface
{
    public function process(string $paymentReference): Response;

    public function validate(array $data): bool;
}
