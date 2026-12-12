<?php

use yii\payment\enum\Status;
use yii\payment\exceptions\BadRequest;
use yii\payment\exceptions\InvalidProviderConfig;
use yii\payment\exceptions\ProviderNotFound;
use yii\payment\Response;
use yii\payment\tests\PaymentTestCase;

/**
 * Gateway::process(): the original "fetch a payment by id" call, which existing applications still use.
 */
class LegacyProcessTest extends PaymentTestCase
{
    public function testAuthorizedPaymentIsSuccess(): void
    {
        $this->addPayment('pay_1', 'order_1', 'authorized');

        $response = $this->gateway()->process('razorpay', 'pay_1');

        $this->assertInstanceOf(Response::class, $response);
        $this->assertSame('pay_1', $response->getPaymentId());
        $this->assertSame(Status::SUCCESS->value, $response->getStatus());
        $this->assertSame('yii\payment\provider\RazorPay', $response->getProvider());
        $this->assertSame(517100.0, $response->getAmount());
    }

    public function testCapturedPaymentIsSuccessToo(): void
    {
        $this->addPayment('pay_1', 'order_1', 'captured');

        $this->assertSame(Status::SUCCESS->value, $this->gateway()->process('razorpay', 'pay_1')->getStatus());
    }

    public function testFailedPaymentThrowsWithTheGatewaysReason(): void
    {
        $this->addPayment('pay_1', 'order_1', 'failed');

        try {
            $this->gateway()->process('razorpay', 'pay_1');
            $this->fail('A failed payment must throw.');
        } catch (BadRequest $e) {
            $this->assertSame('Payment declined by the bank.', $e->getMessage());
        }
        $this->assertSame('FAILED', \Yii::$app->db->createCommand('SELECT status FROM ginni_payment_logs')->queryScalar());
    }

    public function testPaymentWithoutAPhoneNumberDoesNotBreak(): void
    {
        $this->razorpay->addPayment('pay_1', ['order_id' => 'order_1', 'status' => 'captured', 'amount' => 100, 'currency' => 'INR', 'contact' => null]);

        $this->assertSame('', $this->gateway()->process('razorpay', 'pay_1')->getContactPhone());
    }

    public function testUnknownProvider(): void
    {
        $this->expectException(ProviderNotFound::class);
        $this->gateway()->process('unknown', 'pay_1');
    }

    public function testProviderConfiguredWithoutCredentials(): void
    {
        $this->gateway()->providers['razorpay'] = ['class' => \yii\payment\provider\RazorPay::class, 'client' => $this->razorpay];
        $this->expectException(InvalidProviderConfig::class);
        $this->gateway()->process('razorpay', 'pay_1');
    }

    public function testNullCredentialsOverrideIsRefused(): void
    {
        $this->expectException(InvalidProviderConfig::class);
        $this->gateway()->process('razorpay', 'pay_1', ['apiSecret' => null, 'apiKey' => null]);
    }
}
