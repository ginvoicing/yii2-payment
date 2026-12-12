<?php

namespace yii\payment;

use yii\payment\dto\Order;
use yii\payment\dto\OrderRequest;

/**
 * A provider that opens an order on the gateway before the customer pays (Razorpay, Stripe payment intents ...).
 */
interface OrderProviderInterface
{
    /**
     * Opens the order on the gateway. Does not touch the records table: {@see Gateway::createOrder()} does.
     */
    public function createOrder(OrderRequest $request): Order;
}
