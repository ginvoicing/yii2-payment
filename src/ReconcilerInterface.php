<?php

namespace yii\payment;

/**
 * A provider that can ask the gateway whether an order has been paid, without the browser or a webhook telling us.
 *
 * Used by a scheduled job as the safety net for a customer who paid and then closed the page, or for a webhook that
 * never arrived.
 */
interface ReconcilerInterface
{
    /**
     * Looks up the payments the gateway holds for an order.
     *
     * @param string $orderRef The gateway's order id.
     * @return Response|null SUCCESS for a captured payment, PENDING when a payment is authorized but not captured yet,
     *                       null when nobody has paid (failed attempts do not count: the customer may still retry).
     */
    public function reconcileOrder(string $orderRef): ?Response;
}
