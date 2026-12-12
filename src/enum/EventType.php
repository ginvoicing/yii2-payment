<?php

namespace yii\payment\enum;

/**
 * Gateway-neutral meaning of a webhook event. Every provider maps its own event names onto these.
 */
enum EventType: string
{
    case PAID = 'PAID';
    case FAILED = 'FAILED';
    case REFUNDED = 'REFUNDED';
    /** An event this component does not act on (it is still logged). */
    case IGNORED = 'IGNORED';
}
