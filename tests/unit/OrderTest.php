<?php

use yii\base\InvalidArgumentException;
use yii\base\InvalidConfigException;
use yii\payment\dto\OrderRequest;
use yii\payment\enum\RecordStatus;
use yii\payment\exceptions\InvalidProviderConfig;
use yii\payment\exceptions\ProviderNotFound;
use yii\payment\exceptions\UnsupportedOperation;
use yii\payment\Gateway;
use yii\payment\tests\PaymentTestCase;

/**
 * Opening orders: what is sent to the gateway, what is saved, what the browser may see.
 */
class OrderTest extends PaymentTestCase
{
    public function testCreateOrderSavesCreatedRecordWithLocalMeta(): void
    {
        $order = $this->openOrder(517100, 'INR', ['organization_id' => 3943, 'package' => 5]);

        $record = $this->gateway()->findRecord('razorpay', $order->orderRef);
        $this->assertSame(RecordStatus::CREATED, $record->status);
        $this->assertSame(517100, $record->amount);
        $this->assertSame('INR', $record->currency);
        $this->assertNull($record->paymentRef);
        $this->assertSame(['organization_id' => 3943, 'package' => 5], $record->meta);
    }

    public function testGatewayReceivesAmountCurrencyNotesAndCaptureButNeverTheLocalMeta(): void
    {
        $this->openOrder(517100, 'INR', ['organization_id' => 3943]);

        $sent = $this->razorpay->createdOrders[0];
        $this->assertSame(517100, $sent['amount']);
        $this->assertSame('INR', $sent['currency']);
        $this->assertSame('rcpt_1', $sent['receipt']);
        $this->assertSame(['organization' => '3943'], $sent['notes']);
        $this->assertSame(1, $sent['payment_capture']);
        $this->assertArrayNotHasKey('meta', $sent);
        $this->assertStringNotContainsString('3943', json_encode(array_diff_key($sent, ['notes' => 1])));
    }

    public function testCheckoutParametersHoldNoSecret(): void
    {
        $order = $this->openOrder();

        $this->assertSame('rzp_test_dummykey', $order->checkout['key']);
        $this->assertSame($order->orderRef, $order->checkout['order_id']);
        $this->assertSame('razorpay', $order->provider);
        $this->assertStringNotContainsString('dummy_api_secret', json_encode($order));
        $this->assertStringNotContainsString('dummy_webhook_secret', json_encode($order));
    }

    public function testAutoCaptureCanBeSwitchedOff(): void
    {
        $this->gateway()->providers['razorpay']['autoCapture'] = false;
        $this->openOrder();

        $this->assertSame(0, $this->razorpay->createdOrders[0]['payment_capture']);
    }

    public function testRejectsBadAmountAndCurrency(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new OrderRequest(0, 'INR');
    }

    public function testRejectsLowerCaseCurrency(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new OrderRequest(100, 'inr');
    }

    public function testMissingCredentialsAreRefused(): void
    {
        $this->expectException(InvalidProviderConfig::class);
        $this->gateway()->createOrder('razorpay', new OrderRequest(100, 'INR'), ['apiKey' => null, 'apiSecret' => null]);
    }

    public function testCredentialsOverrideNeedsBothParts(): void
    {
        $this->expectException(InvalidProviderConfig::class);
        $this->gateway()->createOrder('razorpay', new OrderRequest(100, 'INR'), ['apiKey' => 'only_key']);
    }

    public function testUnknownProviderIsRefused(): void
    {
        $this->expectException(ProviderNotFound::class);
        $this->gateway()->createOrder('unknown', new OrderRequest(100, 'INR'));
    }

    public function testProviderWithoutCredentialsIsRefusedWhenItNeedsThem(): void
    {
        $gateway = new Gateway([
            'records' => ['connection' => 'db', 'tableName' => 'ginni_payment_records'],
            'providers' => ['razorpay' => ['class' => \yii\payment\provider\RazorPay::class]],
        ]);

        $this->expectException(InvalidProviderConfig::class);
        $gateway->createOrder('razorpay', new OrderRequest(100, 'INR'));
    }

    public function testOrdersNeedTheRecordsSetting(): void
    {
        $gateway = new Gateway([
            'providers' => ['manual' => ['class' => \yii\payment\provider\Manual::class]],
        ]);

        $this->expectException(InvalidConfigException::class);
        $gateway->createOrder('manual', new OrderRequest(100, 'INR'));
    }

    public function testProvidersAreMandatory(): void
    {
        $this->expectException(InvalidConfigException::class);
        new Gateway(['providers' => []]);
    }

    public function testManualProviderCannotVerifyABrowserReturn(): void
    {
        $this->expectException(UnsupportedOperation::class);
        $this->gateway()->verifyReturn('manual', []);
    }

    public function testManualProviderCannotReceiveWebhooks(): void
    {
        $this->expectException(UnsupportedOperation::class);
        $this->gateway()->handleWebhook('manual', '{}', []);
    }
}
