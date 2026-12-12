<?php

use yii\payment\enum\EventType;
use yii\payment\enum\Outcome;
use yii\payment\enum\RecordStatus;
use yii\payment\exceptions\InvalidProviderConfig;
use yii\payment\exceptions\InvalidSignature;
use yii\payment\exceptions\InvalidWebhook;
use yii\payment\tests\PaymentTestCase;

/**
 * Gateway-to-server notifications: signature over the raw body, idempotency, out-of-order events.
 */
class WebhookTest extends PaymentTestCase
{
    public function testOrderPaidMarksTheOrderPaid(): void
    {
        $order = $this->openOrder();
        [$body, $headers] = $this->webhook('order.paid', $this->paymentEntity('pay_1', $order->orderRef), 'evt_1');

        $event = $this->gateway()->handleWebhook('razorpay', $body, $headers);

        $this->assertSame(Outcome::APPLIED, $event->outcome);
        $this->assertSame(EventType::PAID, $event->type);
        $this->assertSame('evt_1', $event->eventId);
        $this->assertSame('razorpay', $event->provider);
        $record = $this->gateway()->findRecord('razorpay', $order->orderRef);
        $this->assertSame(RecordStatus::PAID, $record->status);
        $this->assertSame('pay_1', $record->paymentRef);
        $this->assertSame(517100, $record->paidAmount);
    }

    public function testSecondEventForTheSamePaymentIsAReplay(): void
    {
        $order = $this->openOrder();
        [$bodyA, $headersA] = $this->webhook('order.paid', $this->paymentEntity('pay_1', $order->orderRef), 'evt_1');
        [$bodyB, $headersB] = $this->webhook('payment.captured', $this->paymentEntity('pay_1', $order->orderRef), 'evt_2');

        $first = $this->gateway()->handleWebhook('razorpay', $bodyA, $headersA);
        $second = $this->gateway()->handleWebhook('razorpay', $bodyB, $headersB);
        $resent = $this->gateway()->handleWebhook('razorpay', $bodyA, $headersA);

        $this->assertSame(Outcome::APPLIED, $first->outcome);
        $this->assertSame(Outcome::REPLAY, $second->outcome);
        $this->assertSame(Outcome::REPLAY, $resent->outcome);
    }

    public function testBrowserReturnAfterTheWebhookIsAReplay(): void
    {
        $order = $this->openOrder();
        [$body, $headers] = $this->webhook('order.paid', $this->paymentEntity('pay_1', $order->orderRef));
        $this->gateway()->handleWebhook('razorpay', $body, $headers);
        $this->addPayment('pay_1', $order->orderRef);

        $response = $this->gateway()->verifyReturn('razorpay', $this->returnPayload($order->orderRef, 'pay_1'));

        $this->assertTrue($response->isReplay());
    }

    public function testWebhookAfterTheBrowserReturnIsAReplay(): void
    {
        $order = $this->openOrder();
        $this->addPayment('pay_1', $order->orderRef);
        $this->gateway()->verifyReturn('razorpay', $this->returnPayload($order->orderRef, 'pay_1'));
        [$body, $headers] = $this->webhook('order.paid', $this->paymentEntity('pay_1', $order->orderRef));

        $this->assertSame(Outcome::REPLAY, $this->gateway()->handleWebhook('razorpay', $body, $headers)->outcome);
    }

    public function testWrongSignatureIsRefusedAndLoggedAsRejected(): void
    {
        $order = $this->openOrder();
        [$body, $headers] = $this->webhook('order.paid', $this->paymentEntity('pay_1', $order->orderRef), 'evt_1', 'not_the_secret');

        try {
            $this->gateway()->handleWebhook('razorpay', $body, $headers);
            $this->fail('A wrongly signed webhook must be refused.');
        } catch (InvalidSignature) {
        }

        $this->assertSame(RecordStatus::CREATED, $this->gateway()->findRecord('razorpay', $order->orderRef)->status);
        $rows = \Yii::$app->db->createCommand('SELECT status, payment_id FROM ginni_payment_logs')->queryAll();
        $this->assertSame([['status' => 'REJECTED', 'payment_id' => 'rejected']], $rows);
    }

    public function testASignatureOverAChangedBodyIsRefused(): void
    {
        $order = $this->openOrder();
        [$body, $headers] = $this->webhook('order.paid', $this->paymentEntity('pay_1', $order->orderRef));

        $this->expectException(InvalidSignature::class);
        $this->gateway()->handleWebhook('razorpay', str_replace('517100', '1', $body), $headers);
    }

    public function testMissingSignatureHeaderIsRefused(): void
    {
        $this->expectException(InvalidSignature::class);
        $this->gateway()->handleWebhook('razorpay', '{"event":"order.paid"}', []);
    }

    public function testHeadersAreMatchedWhateverTheirCase(): void
    {
        $order = $this->openOrder();
        [$body, $headers] = $this->webhook('order.paid', $this->paymentEntity('pay_1', $order->orderRef));
        $lower = ['x-razorpay-signature' => [$headers['X-Razorpay-Signature']], 'x-razorpay-event-id' => 'evt_9'];

        $event = $this->gateway()->handleWebhook('razorpay', $body, $lower);

        $this->assertSame(Outcome::APPLIED, $event->outcome);
        $this->assertSame('evt_9', $event->eventId);
    }

    public function testSignedButNotAnEventIsInvalid(): void
    {
        $body = '[]';
        $headers = ['X-Razorpay-Signature' => hash_hmac('sha256', $body, self::WEBHOOK_SECRET)];

        $this->expectException(InvalidWebhook::class);
        $this->gateway()->handleWebhook('razorpay', $body, $headers);
    }

    public function testNoWebhookSecretMeansNothingIsAccepted(): void
    {
        $this->gateway()->providers['razorpay']['webhookSecret'] = null;

        $this->expectException(InvalidProviderConfig::class);
        $this->gateway()->handleWebhook('razorpay', '{}', ['X-Razorpay-Signature' => 'x']);
    }

    public function testAnotherAccountsWebhookSecretCanBeSuppliedPerCall(): void
    {
        $order = $this->openOrder();
        [$body, $headers] = $this->webhook('order.paid', $this->paymentEntity('pay_1', $order->orderRef), 'evt_1', 'organisation_secret');

        $event = $this->gateway()->handleWebhook('razorpay', $body, $headers, ['webhookSecret' => 'organisation_secret']);

        $this->assertSame(Outcome::APPLIED, $event->outcome);
    }

    public function testFailedEventMarksAnOpenOrderFailed(): void
    {
        $order = $this->openOrder();
        [$body, $headers] = $this->webhook('payment.failed', $this->paymentEntity('pay_bad', $order->orderRef, 517100, 'INR', 'failed'));

        $this->assertSame(Outcome::APPLIED, $this->gateway()->handleWebhook('razorpay', $body, $headers)->outcome);
        $this->assertSame(RecordStatus::FAILED, $this->gateway()->findRecord('razorpay', $order->orderRef)->status);
    }

    public function testFailedEventAfterPaidIsIgnored(): void
    {
        $order = $this->openOrder();
        [$paidBody, $paidHeaders] = $this->webhook('order.paid', $this->paymentEntity('pay_1', $order->orderRef));
        $this->gateway()->handleWebhook('razorpay', $paidBody, $paidHeaders);
        [$body, $headers] = $this->webhook('payment.failed', $this->paymentEntity('pay_retry', $order->orderRef, 517100, 'INR', 'failed'), 'evt_2');

        $this->assertSame(Outcome::IGNORED, $this->gateway()->handleWebhook('razorpay', $body, $headers)->outcome);
        $this->assertSame(RecordStatus::PAID, $this->gateway()->findRecord('razorpay', $order->orderRef)->status);
    }

    public function testRefundMarksThePaidOrderRefundedOnce(): void
    {
        $order = $this->openOrder();
        [$paidBody, $paidHeaders] = $this->webhook('order.paid', $this->paymentEntity('pay_1', $order->orderRef));
        $this->gateway()->handleWebhook('razorpay', $paidBody, $paidHeaders);
        [$body, $headers] = $this->webhook('refund.processed', ['refund' => ['entity' => ['id' => 'rfnd_1', 'payment_id' => 'pay_1', 'amount' => 517100]]], 'evt_r');

        $first = $this->gateway()->handleWebhook('razorpay', $body, $headers);
        $second = $this->gateway()->handleWebhook('razorpay', $body, $headers);

        $this->assertSame(Outcome::APPLIED, $first->outcome);
        $this->assertSame(Outcome::REPLAY, $second->outcome);
        $this->assertSame(RecordStatus::REFUNDED, $this->gateway()->findRecord('razorpay', $order->orderRef)->status);
    }

    public function testRefundOfAnUnknownPaymentIsAcknowledged(): void
    {
        [$body, $headers] = $this->webhook('refund.processed', ['refund' => ['entity' => ['id' => 'rfnd_1', 'payment_id' => 'pay_none', 'amount' => 100]]]);

        $this->assertSame(Outcome::UNKNOWN_ORDER, $this->gateway()->handleWebhook('razorpay', $body, $headers)->outcome);
    }

    public function testPaymentForAnOrderWeDidNotCreateIsAcknowledged(): void
    {
        [$body, $headers] = $this->webhook('order.paid', $this->paymentEntity('pay_1', 'order_foreign'));

        $this->assertSame(Outcome::UNKNOWN_ORDER, $this->gateway()->handleWebhook('razorpay', $body, $headers)->outcome);
    }

    public function testPaidAmountDifferentFromTheOrderIsNotApplied(): void
    {
        $order = $this->openOrder(517100);
        [$body, $headers] = $this->webhook('order.paid', $this->paymentEntity('pay_1', $order->orderRef, 100));

        $this->assertSame(Outcome::MISMATCH, $this->gateway()->handleWebhook('razorpay', $body, $headers)->outcome);
        $this->assertSame(RecordStatus::CREATED, $this->gateway()->findRecord('razorpay', $order->orderRef)->status);
    }

    public function testEventsWeDoNotActOnAreIgnoredButLogged(): void
    {
        [$body, $headers] = $this->webhook('payment.authorized', $this->paymentEntity('pay_1', 'order_x', 100, 'INR', 'authorized'));

        $event = $this->gateway()->handleWebhook('razorpay', $body, $headers);

        $this->assertSame(Outcome::IGNORED, $event->outcome);
        $this->assertSame(EventType::IGNORED, $event->type);
        $this->assertSame(1, (int) \Yii::$app->db->createCommand('SELECT COUNT(*) FROM ginni_payment_logs')->queryScalar());
    }

    public function testTheLogHoldsTheEventIdAndOutcome(): void
    {
        $order = $this->openOrder();
        [$body, $headers] = $this->webhook('order.paid', $this->paymentEntity('pay_1', $order->orderRef), 'evt_77');
        $this->gateway()->handleWebhook('razorpay', $body, $headers);

        $row = \Yii::$app->db->createCommand('SELECT * FROM ginni_payment_logs')->queryOne();
        $raw = json_decode($row['raw'], true);
        $this->assertSame('evt_77', $raw['event_id']);
        $this->assertSame('APPLIED', $raw['outcome']);
        $this->assertSame('order.paid', $raw['event']);
    }
}
