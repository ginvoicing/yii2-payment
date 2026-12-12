<?php

use yii\payment\enum\RecordStatus;
use yii\payment\enum\Status;
use yii\payment\exceptions\DuplicateReference;
use yii\payment\exceptions\InvalidSignature;
use yii\payment\exceptions\OrderAlreadyPaid;
use yii\payment\exceptions\PaymentMismatch;
use yii\payment\exceptions\UnknownOrder;
use yii\payment\tests\PaymentTestCase;

/**
 * What the browser reports after paying: signature, real payment, amount, idempotency.
 */
class VerifyReturnTest extends PaymentTestCase
{
    public function testCapturedPaymentMarksTheOrderPaid(): void
    {
        $order = $this->openOrder();
        $this->addPayment('pay_1', $order->orderRef);

        $response = $this->gateway()->verifyReturn('razorpay', $this->returnPayload($order->orderRef, 'pay_1'));

        $this->assertSame(Status::SUCCESS->value, $response->getStatus());
        $this->assertFalse($response->isReplay());
        $this->assertSame('pay_1', $response->getPaymentId());
        $record = $this->gateway()->findRecord('razorpay', $order->orderRef);
        $this->assertSame(RecordStatus::PAID, $record->status);
        $this->assertSame('pay_1', $record->paymentRef);
        $this->assertSame(517100, $record->paidAmount);
        $this->assertSame('upi', $record->method);
        $this->assertNotNull($record->paidAt);
    }

    public function testSecondVerificationOfTheSamePaymentIsAReplay(): void
    {
        $order = $this->openOrder();
        $this->addPayment('pay_1', $order->orderRef);
        $payload = $this->returnPayload($order->orderRef, 'pay_1');

        $first = $this->gateway()->verifyReturn('razorpay', $payload);
        $second = $this->gateway()->verifyReturn('razorpay', $payload);

        $this->assertFalse($first->isReplay());
        $this->assertTrue($second->isReplay());
        $this->assertSame(Status::SUCCESS->value, $second->getStatus());
    }

    public function testWrongSignatureIsRefusedBeforeTheGatewayIsAsked(): void
    {
        $order = $this->openOrder();
        $this->addPayment('pay_1', $order->orderRef);

        try {
            $this->gateway()->verifyReturn('razorpay', $this->returnPayload($order->orderRef, 'pay_1', 'someone_elses_secret'));
            $this->fail('A wrong signature must be refused.');
        } catch (InvalidSignature) {
        }

        $this->assertSame([], $this->razorpay->fetched);
        $this->assertSame(RecordStatus::CREATED, $this->gateway()->findRecord('razorpay', $order->orderRef)->status);
    }

    public function testSignatureForAnotherOrderDoesNotPass(): void
    {
        $orderA = $this->openOrder();
        $orderB = $this->openOrder();
        $this->addPayment('pay_1', $orderA->orderRef);
        $payload = $this->returnPayload($orderA->orderRef, 'pay_1');
        $payload['razorpay_order_id'] = $orderB->orderRef;

        $this->expectException(InvalidSignature::class);
        $this->gateway()->verifyReturn('razorpay', $payload);
    }

    public function testMissingFieldsAreRefused(): void
    {
        $order = $this->openOrder();
        $payload = $this->returnPayload($order->orderRef, 'pay_1');
        unset($payload['razorpay_signature']);

        $this->expectException(InvalidSignature::class);
        $this->gateway()->verifyReturn('razorpay', $payload);
    }

    public function testAuthorizedOnlyIsPendingAndLeavesTheOrderOpen(): void
    {
        $order = $this->openOrder();
        $this->addPayment('pay_1', $order->orderRef, 'authorized');

        $response = $this->gateway()->verifyReturn('razorpay', $this->returnPayload($order->orderRef, 'pay_1'));

        $this->assertSame(Status::PENDING->value, $response->getStatus());
        $this->assertSame(RecordStatus::CREATED, $this->gateway()->findRecord('razorpay', $order->orderRef)->status);
    }

    public function testFailedPaymentIsRecordedAndTheOrderCanStillBePaid(): void
    {
        $order = $this->openOrder();
        $this->addPayment('pay_bad', $order->orderRef, 'failed');
        $this->addPayment('pay_good', $order->orderRef);

        $failed = $this->gateway()->verifyReturn('razorpay', $this->returnPayload($order->orderRef, 'pay_bad'));
        $this->assertSame(Status::FAILED->value, $failed->getStatus());
        $this->assertSame('Payment declined by the bank.', $failed->getError());
        $this->assertSame(RecordStatus::FAILED, $this->gateway()->findRecord('razorpay', $order->orderRef)->status);

        $paid = $this->gateway()->verifyReturn('razorpay', $this->returnPayload($order->orderRef, 'pay_good'));
        $this->assertSame(Status::SUCCESS->value, $paid->getStatus());
        $this->assertSame(RecordStatus::PAID, $this->gateway()->findRecord('razorpay', $order->orderRef)->status);
    }

    public function testAmountThePayerPaidMustEqualTheOrder(): void
    {
        $order = $this->openOrder(517100);
        $this->addPayment('pay_1', $order->orderRef, 'captured', 100);

        try {
            $this->gateway()->verifyReturn('razorpay', $this->returnPayload($order->orderRef, 'pay_1'));
            $this->fail('A payment of a different amount must be refused.');
        } catch (PaymentMismatch) {
        }

        $this->assertSame(RecordStatus::CREATED, $this->gateway()->findRecord('razorpay', $order->orderRef)->status);
    }

    public function testCurrencyMustEqualTheOrder(): void
    {
        $order = $this->openOrder(517100, 'INR');
        $this->addPayment('pay_1', $order->orderRef, 'captured', 517100, 'USD');

        $this->expectException(PaymentMismatch::class);
        $this->gateway()->verifyReturn('razorpay', $this->returnPayload($order->orderRef, 'pay_1'));
    }

    public function testPaymentOfAnotherOrderIsRefused(): void
    {
        $order = $this->openOrder();
        $this->addPayment('pay_1', 'order_someone_else');

        $this->expectException(PaymentMismatch::class);
        $this->gateway()->verifyReturn('razorpay', $this->returnPayload($order->orderRef, 'pay_1'));
    }

    public function testOrderNotCreatedByUsIsUnknown(): void
    {
        $this->addPayment('pay_1', 'order_foreign');

        $this->expectException(UnknownOrder::class);
        $this->gateway()->verifyReturn('razorpay', $this->returnPayload('order_foreign', 'pay_1'));
    }

    public function testOnePaymentCannotPayTwoOrders(): void
    {
        $orderA = $this->openOrder();
        $orderB = $this->openOrder();
        $this->addPayment('pay_1', $orderA->orderRef);
        $this->gateway()->verifyReturn('razorpay', $this->returnPayload($orderA->orderRef, 'pay_1'));

        // The fake now claims the same payment belongs to order B: the unique payment reference must refuse it.
        $this->addPayment('pay_1', $orderB->orderRef);
        $this->expectException(DuplicateReference::class);
        $this->gateway()->verifyReturn('razorpay', $this->returnPayload($orderB->orderRef, 'pay_1'));
    }

    public function testPaidOrderRefusesADifferentPayment(): void
    {
        $order = $this->openOrder();
        $this->addPayment('pay_1', $order->orderRef);
        $this->addPayment('pay_2', $order->orderRef);
        $this->gateway()->verifyReturn('razorpay', $this->returnPayload($order->orderRef, 'pay_1'));

        $this->expectException(OrderAlreadyPaid::class);
        $this->gateway()->verifyReturn('razorpay', $this->returnPayload($order->orderRef, 'pay_2'));
    }

    public function testEveryVerificationIsLoggedWithoutSecrets(): void
    {
        $order = $this->openOrder();
        $this->addPayment('pay_1', $order->orderRef);
        $this->gateway()->verifyReturn('razorpay', $this->returnPayload($order->orderRef, 'pay_1'));

        $rows = \Yii::$app->db->createCommand('SELECT * FROM ginni_payment_logs')->queryAll();
        $this->assertCount(1, $rows);
        $this->assertSame('pay_1', $rows[0]['payment_id']);
        $this->assertSame('SUCCESS', $rows[0]['status']);
        $this->assertStringNotContainsString('dummy_api_secret', json_encode($rows));
    }
}
