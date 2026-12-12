<?php

namespace yii\payment\enum;

/**
 * Life cycle of one row in the payment records table.
 */
enum RecordStatus: string
{
    /** The order exists and waits for a payment. */
    case CREATED = 'created';
    /** A payment was confirmed. Final, except for a refund. */
    case PAID = 'paid';
    /** The last attempt failed; the order can still be paid. */
    case FAILED = 'failed';
    /** The payment was refunded. */
    case REFUNDED = 'refunded';
}
