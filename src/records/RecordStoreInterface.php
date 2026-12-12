<?php

namespace yii\payment\records;

use yii\payment\exceptions\DuplicateReference;
use yii\payment\exceptions\OrderAlreadyPaid;
use yii\payment\exceptions\UnknownOrder;

/**
 * The payment records table: one row per order, and the single place that makes payments idempotent.
 */
interface RecordStoreInterface
{
    /**
     * Saves a new order with status `created`.
     *
     * @param array<string,mixed> $meta Local context, stored as JSON and never sent to a gateway.
     */
    public function create(string $provider, string $orderRef, int $amount, string $currency, array $meta = []): Record;

    public function findByOrder(string $provider, string $orderRef): ?Record;

    public function findByPayment(string $provider, string $paymentRef): ?Record;

    /**
     * Marks the order paid, atomically (one UPDATE guarded by the current status).
     *
     * @param array<string,mixed> $raw Payload to keep with the record.
     * @return bool True when this call made the change; false when the same payment was already recorded.
     * @throws UnknownOrder When no such order exists.
     * @throws DuplicateReference When `$paymentRef` already belongs to another order.
     * @throws OrderAlreadyPaid When the order was paid with a different payment reference.
     */
    public function markPaid(
        string $provider,
        string $orderRef,
        string $paymentRef,
        int $paidAmount,
        ?string $method,
        array $raw,
        \DateTimeImmutable $paidAt
    ): bool;

    /**
     * Marks the last attempt failed. A paid or refunded order is never changed.
     *
     * @return bool True when the status changed.
     */
    public function markFailed(string $provider, string $orderRef, ?string $paymentRef, array $raw): bool;

    /**
     * Marks a paid order refunded.
     *
     * @return bool True when the status changed; false when it was already refunded.
     * @throws UnknownOrder When no order carries this payment reference.
     */
    public function markRefunded(string $provider, string $paymentRef, array $raw): bool;
}
