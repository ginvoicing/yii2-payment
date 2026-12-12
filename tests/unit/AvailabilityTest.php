<?php

use yii\base\InvalidArgumentException;
use yii\payment\dto\OrderRequest;
use yii\payment\exceptions\ProviderNotAvailable;
use yii\payment\OrderProviderInterface;
use yii\payment\provider\RazorPay;
use yii\payment\ReturnVerifierInterface;
use yii\payment\tests\PaymentTestCase;

/**
 * Which providers are offered for a country and a currency, and how an application overrides the defaults.
 */
class AvailabilityTest extends PaymentTestCase
{
    private function request(string $currency = 'INR', ?string $country = 'IN'): OrderRequest
    {
        return new OrderRequest(100, $currency, country: $country);
    }

    public function testOrderInAnAllowedCountryAndCurrencyIsOpened(): void
    {
        $order = $this->gateway()->createOrder('razorpay', $this->request());

        $this->assertNotNull($this->gateway()->findRecord('razorpay', $order->orderRef));
    }

    public function testCountryOutsideTheListIsRefusedBeforeTheGatewayIsCalled(): void
    {
        try {
            $this->gateway()->createOrder('razorpay', $this->request('INR', 'CA'));
            $this->fail('Razorpay is configured for India only.');
        } catch (ProviderNotAvailable $e) {
            $this->assertStringContainsString('not available in CA', $e->getMessage());
        }

        $this->assertSame([], $this->razorpay->createdOrders);
        $this->assertSame(0, (int) \Yii::$app->db->createCommand('SELECT COUNT(*) FROM ginni_payment_records')->queryScalar());
    }

    public function testNoCountryGivenMeansNoCountryCheck(): void
    {
        $order = $this->gateway()->createOrder('razorpay', $this->request('INR', null));

        $this->assertNotNull($order->orderRef);
    }

    public function testProviderWithoutACountryListIsAvailableEverywhere(): void
    {
        $order = $this->gateway()->createOrder('manual', $this->request('USD', 'CA'));

        $this->assertStringStartsWith('man_', $order->orderRef);
    }

    public function testCountryListIsCaseInsensitive(): void
    {
        $this->gateway()->providers['razorpay']['countries'] = ['in'];

        $this->assertNotNull($this->gateway()->createOrder('razorpay', $this->request())->orderRef);
    }

    public function testRazorpayTakesOnlyRupeesByDefault(): void
    {
        $this->expectException(ProviderNotAvailable::class);
        $this->gateway()->createOrder('razorpay', $this->request('USD'));
    }

    public function testTheApplicationCanOverrideTheDefaultCurrencies(): void
    {
        $this->gateway()->providers['razorpay']['currencies'] = ['inr', 'USD'];

        $order = $this->gateway()->createOrder('razorpay', $this->request('USD'));

        $this->assertSame('USD', $order->currency);
    }

    public function testAnEmptyOverrideAllowsNothing(): void
    {
        $this->gateway()->providers['razorpay']['currencies'] = [];

        $this->expectException(ProviderNotAvailable::class);
        $this->gateway()->createOrder('razorpay', $this->request('INR'));
    }

    public function testTheProvidersDefaultsAreReadable(): void
    {
        $razorpay = new RazorPay();

        $this->assertSame(['INR'], $razorpay->getAllowedCurrencies());
        $this->assertTrue($razorpay->supportsCurrency('inr'));
        $this->assertFalse($razorpay->supportsCurrency('USD'));
        $this->assertTrue($razorpay->supportsCountry('IN'), 'No country list means everywhere.');
    }

    public function testAvailableProvidersForACountry(): void
    {
        $this->assertSame(['razorpay', 'manual'], $this->gateway()->availableProviders('IN'));
        $this->assertSame(['manual'], $this->gateway()->availableProviders('CA'));
    }

    public function testCustomerFacingGatewaysExcludeOfflineProviders(): void
    {
        $this->assertSame(['razorpay'], $this->gateway()->availableProviders('IN', ReturnVerifierInterface::class));
        $this->assertSame([], $this->gateway()->availableProviders('CA', ReturnVerifierInterface::class));
    }

    public function testAvailableProvidersCanBeFilteredByCurrency(): void
    {
        $this->assertSame(['razorpay', 'manual'], $this->gateway()->availableProviders('IN', OrderProviderInterface::class, 'INR'));
        $this->assertSame(['manual'], $this->gateway()->availableProviders('IN', OrderProviderInterface::class, 'USD'));
    }

    public function testConfigurationOrderDecidesTheDefault(): void
    {
        $providers = $this->gateway()->providers;
        $this->gateway()->providers = ['second' => $providers['razorpay'], 'first' => $providers['razorpay']];

        $this->assertSame(['second', 'first'], $this->gateway()->availableProviders('IN', ReturnVerifierInterface::class));
    }

    public function testMoneyThatAlreadyMovedIsNeverRefusedByCountry(): void
    {
        $order = $this->openOrder();
        $this->addPayment('pay_1', $order->orderRef);
        $this->gateway()->providers['razorpay']['countries'] = ['CA'];
        [$body, $headers] = $this->webhook('order.paid', $this->paymentEntity('pay_1', $order->orderRef));

        $response = $this->gateway()->verifyReturn('razorpay', $this->returnPayload($order->orderRef, 'pay_1'));
        $event = $this->gateway()->handleWebhook('razorpay', $body, $headers);

        $this->assertSame('SUCCESS', $response->getStatus());
        $this->assertSame(\yii\payment\enum\Outcome::REPLAY, $event->outcome);
    }

    public function testCountryCodeMustBeTwoUpperCaseLetters(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new OrderRequest(100, 'INR', country: 'IND');
    }
}
