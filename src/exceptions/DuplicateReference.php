<?php

namespace yii\payment\exceptions;

/**
 * A payment reference is already used by another order.
 */
class DuplicateReference extends BadRequest
{
    public function getName(): string
    {
        return 'DUPLICATE_REFERENCE';
    }
}
