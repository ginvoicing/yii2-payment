<?php

namespace yii\payment\exceptions;

/**
 * The provider is not offered for this country or currency (its `countries` or `currencies` setting).
 */
class ProviderNotAvailable extends BadRequest
{
    public function getName(): string
    {
        return 'PROVIDER_NOT_AVAILABLE';
    }
}
