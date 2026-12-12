<?php

namespace yii\payment\provider;

use yii\payment\dto\OfflinePayment;
use yii\payment\dto\Order;
use yii\payment\dto\OrderRequest;
use yii\payment\enum\Status;
use yii\payment\OfflineProviderInterface;
use yii\payment\OrderProviderInterface;
use yii\payment\Response;

/**
 * Money received outside any gateway: UPI to a handle, bank transfer, cash, cheque. A person checks the proof and
 * records it with {@see \yii\payment\Gateway::recordPayment()}. Needs no keys.
 */
class Manual extends Base implements OrderProviderInterface, OfflineProviderInterface
{
    /** {@inheritdoc} */
    public function createOrder(OrderRequest $request): Order
    {
        return new Order('', 'man_' . bin2hex(random_bytes(8)), $request->amount, $request->currency);
    }

    /** {@inheritdoc} */
    public function recordPayment(OfflinePayment $payment): Response
    {
        $response = new Response();
        $response->setRaw([
            'method' => $payment->method,
            'reference' => $payment->reference,
            'received_at' => $payment->receivedAt->format(DATE_ATOM),
            'note' => $payment->note,
            'recorded_by' => $payment->recordedBy,
        ]);
        $response->setPaymentId($payment->reference);
        $response->setOrderId($payment->orderRef);
        $response->setAmount((float) $payment->amount);
        $response->setMethod($payment->method);
        $response->setContactEmail(null);
        $response->setContactPhone(null);
        $response->setProvider(static::class);
        $response->setStatus(Status::SUCCESS->value);
        return $response;
    }
}
