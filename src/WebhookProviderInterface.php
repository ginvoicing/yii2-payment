<?php

namespace yii\payment;

use yii\payment\dto\PaymentEvent;
use yii\payment\exceptions\InvalidSignature;
use yii\payment\exceptions\InvalidWebhook;

/**
 * A provider that receives the gateway's server-to-server notifications.
 */
interface WebhookProviderInterface
{
    /**
     * Verifies the signature over the RAW body and turns the gateway's event into a {@see PaymentEvent}.
     *
     * @param string $rawBody The request body exactly as received, never parsed and re-encoded.
     * @param array<string,string|string[]> $headers The request headers, any case.
     * @throws InvalidSignature When the signature is missing or wrong.
     * @throws InvalidWebhook When the body cannot be understood.
     */
    public function parseWebhook(string $rawBody, array $headers): PaymentEvent;
}
