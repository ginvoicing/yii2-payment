<?php

namespace yii\payment\exceptions;

/**
 * The order was already paid with a different payment.
 */
class OrderAlreadyPaid extends BadRequest
{
    public function getName(): string
    {
        return 'ORDER_ALREADY_PAID';
    }
}
