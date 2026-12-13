<?php

use yii\base\InvalidArgumentException;
use yii\payment\dto\OfflinePayment;
use yii\payment\dto\OrderRequest;
use yii\payment\enum\RecordStatus;
use yii\payment\enum\Status;
use yii\payment\exceptions\DuplicateReference;
use yii\payment\exceptions\OrderAlreadyPaid;
use yii\payment\exceptions\UnknownOrder;
use yii\payment\tests\PaymentTestCase;

/**
 * Money received outside a gateway (UPI, bank transfer) and recorded by a person.
 */
class ManualPaymentTest extends PaymentTestCase
{
    private function manualOrder(int $amount = 517100): string
    {
        return $this->gateway()->createOrder('manual', new OrderRequest($amount, 'INR', null, [], ['organization_id' => 3943]))->orderRef;
    }

    private function payment(string $orderRef, string $reference = 'UTR123456', int $amount = 517100, string $method = 'bank_transfer'): OfflinePayment
    {
        return new OfflinePayment($orderRef, $method, $reference, $amount, new DateTimeImmutable('2026-12-12 10:30:00', new DateTimeZone('Asia/Kolkata')), 'checked in statement', 'admin-1');
    }

    public function testManualOrderNeedsNoKeysAndGetsItsOwnReference(): void
    {
        $orderRef = $this->manualOrder();

        $this->assertStringStartsWith('man_', $orderRef);
        $this->assertSame(RecordStatus::CREATED, $this->gateway()->findRecord('manual', $orderRef)->status);
    }

    public function testRecordingMarksTheOrderPaidWithWhatWasReceived(): void
    {
        $orderRef = $this->manualOrder();

        $response = $this->gateway()->recordPayment('manual', $this->payment($orderRef));

        $this->assertSame(Status::SUCCESS->value, $response->getStatus());
        $this->assertFalse($response->isReplay());
        $this->assertSame('INR', $response->getCurrency());
        $record = $this->gateway()->findRecord('manual', $orderRef);
        $this->assertSame(RecordStatus::PAID, $record->status);
        $this->assertSame('UTR123456', $record->paymentRef);
        $this->assertSame('bank_transfer', $record->method);
        $this->assertSame(517100, $record->paidAmount);
        $this->assertSame('2026-12-12 05:00:00', $record->paidAt, 'Stored in UTC.');
        $this->assertSame('admin-1', $record->raw['recorded_by']);
        $this->assertSame('checked in statement', $record->raw['note']);
    }

    public function testAmountReceivedMayDifferFromTheOrderAndBothAreKept(): void
    {
        $orderRef = $this->manualOrder(517100);

        $this->gateway()->recordPayment('manual', $this->payment($orderRef, 'UPI9', 500000, 'upi'));

        $record = $this->gateway()->findRecord('manual', $orderRef);
        $this->assertSame(517100, $record->amount);
        $this->assertSame(500000, $record->paidAmount);
    }

    public function testSavingTheSamePaymentTwiceIsAReplay(): void
    {
        $orderRef = $this->manualOrder();

        $first = $this->gateway()->recordPayment('manual', $this->payment($orderRef));
        $second = $this->gateway()->recordPayment('manual', $this->payment($orderRef));

        $this->assertFalse($first->isReplay());
        $this->assertTrue($second->isReplay());
        $this->assertSame(1, (int) \Yii::$app->db->createCommand('SELECT COUNT(*) FROM ginni_payment_records WHERE status = :s', ['s' => 'paid'])->queryScalar());
    }

    public function testOneReferenceCannotPayTwoOrders(): void
    {
        $orderA = $this->manualOrder();
        $orderB = $this->manualOrder();
        $this->gateway()->recordPayment('manual', $this->payment($orderA, 'UTR1'));

        try {
            $this->gateway()->recordPayment('manual', $this->payment($orderB, 'UTR1'));
            $this->fail('A reference already used for another order must be refused.');
        } catch (DuplicateReference) {
        }

        $this->assertSame(RecordStatus::CREATED, $this->gateway()->findRecord('manual', $orderB)->status);
    }

    public function testPaidOrderRefusesAnotherReference(): void
    {
        $orderRef = $this->manualOrder();
        $this->gateway()->recordPayment('manual', $this->payment($orderRef, 'UTR1'));

        $this->expectException(OrderAlreadyPaid::class);
        $this->gateway()->recordPayment('manual', $this->payment($orderRef, 'UTR2'));
    }

    public function testUnknownOrderIsRefused(): void
    {
        $this->expectException(UnknownOrder::class);
        $this->gateway()->recordPayment('manual', $this->payment('man_does_not_exist'));
    }

    public function testRazorpayOrdersCannotBeRecordedAsManual(): void
    {
        $order = $this->openOrder();

        $this->expectException(UnknownOrder::class);
        $this->gateway()->recordPayment('manual', $this->payment($order->orderRef));
    }

    public function testReferenceIsRequired(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->payment('man_x', '   ');
    }

    public function testAmountMustBePositive(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->payment('man_x', 'UTR1', 0);
    }

    public function testZeroIsRefusedForAnyOtherMethod(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->payment('man_x', 'UTR1', 0, 'upi');
    }

    public function testNegativeAmountIsRefusedEvenWhenComplimentary(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->payment('man_x', 'FREE1', -100, OfflinePayment::METHOD_COMPLIMENTARY);
    }

    public function testComplimentaryMustBeExactlyZero(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->payment('man_x', 'FREE1', 100, OfflinePayment::METHOD_COMPLIMENTARY);
    }

    public function testComplimentaryPaymentIsPaidForZeroAndTheOrderKeepsItsPrice(): void
    {
        $orderRef = $this->manualOrder(517100);

        $response = $this->gateway()->recordPayment('manual', $this->payment($orderRef, 'FREE-launch-1', 0, OfflinePayment::METHOD_COMPLIMENTARY));

        $this->assertSame(Status::SUCCESS->value, $response->getStatus());
        $record = $this->gateway()->findRecord('manual', $orderRef);
        $this->assertSame(RecordStatus::PAID, $record->status);
        $this->assertSame(517100, $record->amount, 'The price that was waived.');
        $this->assertSame(0, $record->paidAmount);
        $this->assertSame('complimentary', $record->method);
    }

    public function testComplimentaryReferenceIsUniqueLikeAnyOther(): void
    {
        $first = $this->manualOrder();
        $second = $this->manualOrder();
        $this->gateway()->recordPayment('manual', $this->payment($first, 'FREE-1', 0, OfflinePayment::METHOD_COMPLIMENTARY));

        $this->assertTrue($this->gateway()->recordPayment('manual', $this->payment($first, 'FREE-1', 0, OfflinePayment::METHOD_COMPLIMENTARY))->isReplay());
        $this->expectException(\yii\payment\exceptions\DuplicateReference::class);
        $this->gateway()->recordPayment('manual', $this->payment($second, 'FREE-1', 0, OfflinePayment::METHOD_COMPLIMENTARY));
    }

    public function testMethodAndReferenceHaveALengthLimit(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->payment('man_x', str_repeat('x', 101));
    }

    public function testRecordingIsLoggedWithoutPayerData(): void
    {
        $orderRef = $this->manualOrder();
        $this->gateway()->recordPayment('manual', $this->payment($orderRef));

        $row = \Yii::$app->db->createCommand('SELECT * FROM ginni_payment_logs')->queryOne();
        $this->assertSame('UTR123456', $row['payment_id']);
        $this->assertSame('SUCCESS', $row['status']);
        $this->assertSame('INR', $row['currency']);
    }
}
