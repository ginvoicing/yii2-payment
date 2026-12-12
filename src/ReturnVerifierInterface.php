<?php

namespace yii\payment;

use yii\payment\exceptions\InvalidSignature;

/**
 * A provider that can check what the customer's browser reports after paying.
 */
interface ReturnVerifierInterface
{
    /**
     * Checks the signature the gateway gave the browser and fetches the real payment from the gateway.
     * Never trusts the amounts in `$payload`.
     *
     * @param array<string,mixed> $payload What the browser posted back (for Razorpay: razorpay_order_id,
     *                                     razorpay_payment_id, razorpay_signature).
     * @return Response Status SUCCESS only for a captured payment, PENDING while the gateway is still working,
     *                  FAILED otherwise.
     * @throws InvalidSignature When the signature does not match.
     */
    public function verifyReturn(array $payload): Response;
}
