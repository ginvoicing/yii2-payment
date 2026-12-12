<?php

namespace yii\payment\exceptions;

/**
 * No order with this reference exists in the records table.
 */
class UnknownOrder extends BadRequest
{
    public function getName(): string
    {
        return 'UNKNOWN_ORDER';
    }
}
