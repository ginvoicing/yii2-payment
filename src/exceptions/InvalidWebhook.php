<?php

namespace yii\payment\exceptions;

/**
 * A webhook body or its headers cannot be understood (not JSON, signature header missing).
 */
class InvalidWebhook extends BadRequest
{
    public function getName(): string
    {
        return 'INVALID_WEBHOOK';
    }
}
