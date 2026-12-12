<?php

namespace yii\payment\enum;

/**
 * What {@see \yii\payment\Gateway::handleWebhook()} did with a verified event. The caller applies its own business
 * effect (upgrade a plan, ship goods) only for APPLIED, and acknowledges (HTTP 2xx) for every outcome.
 */
enum Outcome: string
{
    /** The record changed state now: act on it. */
    case APPLIED = 'APPLIED';
    /** The record was already in that state (a repeated or second event for the same payment): do nothing. */
    case REPLAY = 'REPLAY';
    /** An event type we do not act on, or one that must not change a record (for example failed after paid). */
    case IGNORED = 'IGNORED';
    /** No order of ours matches (an order made outside this component): acknowledge and move on. */
    case UNKNOWN_ORDER = 'UNKNOWN_ORDER';
    /** The paid amount or currency differs from the order: do not apply, investigate. */
    case MISMATCH = 'MISMATCH';
}
