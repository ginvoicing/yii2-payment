<?php

use yii\payment\enum\RecordStatus;
use yii\payment\enum\Status;
use yii\payment\exceptions\PaymentMismatch;
use yii\payment\exceptions\UnknownOrder;
use yii\payment\exceptions\UnsupportedOperation;
use yii\payment\tests\PaymentTestCase;

/**
 * Gateway::reconcileOrder(): finding out at the gateway that an order was paid when neither the browser nor a webhook
 * told us.
 */
class ReconcileOrderTest extends PaymentTestCase
{
    public function testCapturedPaymentMarksTheOrderPaid(): void
    {
        $order = $this->openOrder();
        $this->addPayment('pay_1', $order->orderRef);

        $response = $this->gateway()->reconcileOrder('razorpay', $order->orderRef);

        $this->assertSame(Status::SUCCESS->value, $response->getStatus());
        $this->assertFalse($response->isReplay());
        $record = $this->gateway()->findRecord('razorpay', $order->orderRef);
        $this->assertSame(RecordStatus::PAID, $record->status);
        $this->assertSame('pay_1', $record->paymentRef);
        $this->assertSame(517100, $record->paidAmount);
    }

    public function testRunningTwiceIsAReplay(): void
    {
        $order = $this->openOrder();
        $this->addPayment('pay_1', $order->orderRef);

        $this->gateway()->reconcileOrder('razorpay', $order->orderRef);
        $second = $this->gateway()->reconcileOrder('razorpay', $order->orderRef);

        $this->assertTrue($second->isReplay());
    }

    public function testAfterTheBrowserAlreadyConfirmedItIsAReplay(): void
    {
        $order = $this->openOrder();
        $this->addPayment('pay_1', $order->orderRef);
        $this->gateway()->verifyReturn('razorpay', $this->returnPayload($order->orderRef, 'pay_1'));

        $this->assertTrue($this->gateway()->reconcileOrder('razorpay', $order->orderRef)->isReplay());
    }

    public function testOrderNobodyPaidReturnsNull(): void
    {
        $order = $this->openOrder();

        $this->assertNull($this->gateway()->reconcileOrder('razorpay', $order->orderRef));
        $this->assertSame(RecordStatus::CREATED, $this->gateway()->findRecord('razorpay', $order->orderRef)->status);
    }

    public function testFailedAttemptsDoNotCloseTheOrder(): void
    {
        $order = $this->openOrder();
        $this->addPayment('pay_1', $order->orderRef, 'failed');

        $this->assertNull($this->gateway()->reconcileOrder('razorpay', $order->orderRef));
        $this->assertSame(RecordStatus::CREATED, $this->gateway()->findRecord('razorpay', $order->orderRef)->status);
    }

    public function testAuthorizedOnlyIsPendingAndChangesNothing(): void
    {
        $order = $this->openOrder();
        $this->addPayment('pay_1', $order->orderRef, 'authorized');

        $response = $this->gateway()->reconcileOrder('razorpay', $order->orderRef);

        $this->assertSame(Status::PENDING->value, $response->getStatus());
        $this->assertSame(RecordStatus::CREATED, $this->gateway()->findRecord('razorpay', $order->orderRef)->status);
    }

    public function testCapturedAfterAFailedAttemptWins(): void
    {
        $order = $this->openOrder();
        $this->addPayment('pay_1', $order->orderRef, 'failed');
        $this->addPayment('pay_2', $order->orderRef);

        $this->assertSame('pay_2', $this->gateway()->reconcileOrder('razorpay', $order->orderRef)->getPaymentId());
    }

    public function testWrongAmountIsRefusedAndNotRecorded(): void
    {
        $order = $this->openOrder();
        $this->addPayment('pay_1', $order->orderRef, 'captured', 100);

        $this->expectException(PaymentMismatch::class);
        try {
            $this->gateway()->reconcileOrder('razorpay', $order->orderRef);
        } finally {
            $this->assertSame(RecordStatus::CREATED, $this->gateway()->findRecord('razorpay', $order->orderRef)->status);
        }
    }

    public function testUnknownOrder(): void
    {
        $this->expectException(UnknownOrder::class);
        $this->gateway()->reconcileOrder('razorpay', 'order_nope');
    }

    public function testProviderThatCannotLookUpAnOrder(): void
    {
        $this->expectException(UnsupportedOperation::class);
        $this->gateway()->reconcileOrder('manual', 'anything');
    }
}
