<?php

namespace yii\payment\dto;

use DateTimeImmutable;
use yii\base\InvalidArgumentException;

/**
 * Money received outside any gateway (UPI to a personal handle, bank transfer, cash, cheque) and recorded by a person.
 */
final readonly class OfflinePayment
{
    /**
     * The method of a grant that costs the payer nothing (a 100% discount). It is the only payment that may, and must,
     * have an amount of zero; the order keeps its price, so the record shows what was waived.
     */
    public const METHOD_COMPLIMENTARY = 'complimentary';

    /**
     * @param string $orderRef The order this payment is for (from {@see \yii\payment\Gateway::createOrder()}).
     * @param string $method Free label, at most 30 characters, for example `upi`, `bank_transfer`, `cash`.
     * @param string $reference The payer-side proof (UPI transaction id, bank UTR, cheque number). Unique per provider:
     *                          the same reference can never be recorded for two orders.
     * @param int $amount Amount really received, in the smallest currency unit. May differ from the order's amount.
     *                    Above zero, except for {@see METHOD_COMPLIMENTARY}, which is exactly zero.
     * @param DateTimeImmutable $receivedAt When the money arrived.
     * @param string|null $note Free text.
     * @param string|null $recordedBy Opaque id of the person who recorded it (your user id).
     */
    public function __construct(
        public string $orderRef,
        public string $method,
        public string $reference,
        public int $amount,
        public DateTimeImmutable $receivedAt,
        public ?string $note = null,
        public ?string $recordedBy = null,
    ) {
        if (trim($orderRef) === '' || trim($reference) === '' || trim($method) === '') {
            throw new InvalidArgumentException('Order, method and reference are required.');
        }
        if (strlen($method) > 30 || strlen($reference) > 100) {
            throw new InvalidArgumentException('Method is at most 30 and reference at most 100 characters.');
        }
        if ($method === self::METHOD_COMPLIMENTARY) {
            if ($amount !== 0) {
                throw new InvalidArgumentException('A complimentary payment has an amount of zero.');
            }
        } elseif ($amount <= 0) {
            throw new InvalidArgumentException('Received amount must be above zero.');
        }
    }
}
