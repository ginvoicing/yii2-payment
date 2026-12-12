<?php

namespace yii\payment;

use yii\payment\dto\OfflinePayment;

/**
 * A provider for money received outside any gateway and recorded by a person (UPI, bank transfer, cash).
 */
interface OfflineProviderInterface
{
    /**
     * Describes the recorded payment as a {@see Response} (status SUCCESS). Does not touch the records table:
     * {@see Gateway::recordPayment()} does.
     */
    public function recordPayment(OfflinePayment $payment): Response;
}
