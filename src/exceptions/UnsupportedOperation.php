<?php

namespace yii\payment\exceptions;

/**
 * The chosen provider does not support this operation.
 */
class UnsupportedOperation extends BadRequest
{
    public function getName(): string
    {
        return 'UNSUPPORTED_OPERATION';
    }
}
