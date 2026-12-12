<?php

namespace yii\payment\enum;

/**
 * Result of a payment as seen by the gateway, returned in {@see \yii\payment\Response}.
 */
enum Status: string
{
    /** The payment is captured: the money is ours. */
    case SUCCESS = 'SUCCESS';
    /** The payment failed or was refused. */
    case FAILED = 'FAILED';
    /** The gateway has not finished (for example authorized, not yet captured). Wait for the webhook. */
    case PENDING = 'PENDING';
}
