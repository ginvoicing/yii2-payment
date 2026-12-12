<?php

namespace yii\payment\records;

use yii\payment\enum\RecordStatus;

/**
 * One row of the payment records table.
 */
final readonly class Record
{
    /**
     * @param int $id Row id.
     * @param string $provider Provider name.
     * @param string $orderRef Gateway order id.
     * @param string|null $paymentRef Gateway payment id or offline reference; null until paid.
     * @param int $amount Amount the order asked for, smallest currency unit.
     * @param string $currency Three letter code.
     * @param RecordStatus $status Current state.
     * @param int|null $paidAmount Amount really paid; null until paid. For gateways it equals `$amount`.
     * @param string|null $method upi, card, bank_transfer ...
     * @param array<string,mixed> $meta Local context saved at order creation.
     * @param array<string,mixed> $raw Last payload kept with the record.
     * @param string|null $paidAt UTC `Y-m-d H:i:s`.
     * @param string $createdAt UTC `Y-m-d H:i:s`.
     */
    public function __construct(
        public int $id,
        public string $provider,
        public string $orderRef,
        public ?string $paymentRef,
        public int $amount,
        public string $currency,
        public RecordStatus $status,
        public ?int $paidAmount,
        public ?string $method,
        public array $meta,
        public array $raw,
        public ?string $paidAt,
        public string $createdAt,
    ) {
    }
}
