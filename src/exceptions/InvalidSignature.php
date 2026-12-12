<?php

namespace yii\payment\exceptions;

/**
 * A signature did not match: the request is not from the gateway (or the secret is wrong).
 */
class InvalidSignature extends BadRequest
{
    public function getName(): string
    {
        return 'INVALID_SIGNATURE';
    }
}
