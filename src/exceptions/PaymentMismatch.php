<?php

namespace yii\payment\exceptions;

/**
 * The paid amount or currency differs from the order.
 */
class PaymentMismatch extends BadRequest
{
    public function getName(): string
    {
        return 'PAYMENT_MISMATCH';
    }
}
