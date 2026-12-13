<?php

namespace yii\payment;

use yii\base\Component;
use yii\base\InvalidConfigException;
use yii\payment\dto\OfflinePayment;
use yii\payment\dto\Order;
use yii\payment\dto\OrderRequest;
use yii\payment\dto\PaymentEvent;
use yii\payment\enum\EventType;
use yii\payment\enum\Outcome;
use yii\payment\enum\Status;
use yii\payment\exceptions\BadRequest;
use yii\payment\exceptions\DuplicateReference;
use yii\payment\exceptions\InvalidProviderConfig;
use yii\payment\exceptions\InvalidSignature;
use yii\payment\exceptions\InvalidWebhook;
use yii\payment\exceptions\OrderAlreadyPaid;
use yii\payment\exceptions\PaymentMismatch;
use yii\payment\exceptions\ProviderNotAvailable;
use yii\payment\exceptions\ProviderNotFound;
use yii\payment\exceptions\UnknownOrder;
use yii\payment\exceptions\UnsupportedOperation;
use yii\payment\logging\Logger;
use yii\payment\logging\LoggerInterface;
use yii\payment\records\Record;
use yii\payment\records\RecordStore;
use yii\payment\records\RecordStoreInterface;

/**
 * The payment component: one idempotent API over many providers.
 *
 * Register it as the `payment` application component:
 *
 * ```php
 * 'payment' => [
 *     'class' => \yii\payment\Gateway::class,
 *     'logging' => ['connection' => 'db', 'tableName' => '{{%payment_logger}}'],
 *     'records' => ['connection' => 'db', 'tableName' => '{{%payment_records}}'],
 *     'providers' => [
 *         'razorpay' => ['class' => \yii\payment\provider\RazorPay::class, 'apiKey' => '...', 'apiSecret' => '...', 'webhookSecret' => '...'],
 *         'manual' => ['class' => \yii\payment\provider\Manual::class],
 *     ],
 * ],
 * ```
 *
 * Flows (the caller applies its own business effect only when told the payment is new):
 *  - online: {@see createOrder()}, the browser pays, then {@see verifyReturn()} and/or {@see handleWebhook()};
 *  - offline: {@see createOrder()} on the `manual` provider, then {@see recordPayment()}.
 */
class Gateway extends Component
{
    /**
     * @var array Providers by name: `name => [class, apiKey, apiSecret, webhookSecret, ...]`.
     */
    public array $providers = [];

    /**
     * @var false|array Append-only audit log of every processed payment and webhook. Example:
     *                  `['connection' => 'db', 'tableName' => '{{%payment_logger}}']`.
     */
    public false|array $logging = false;

    /**
     * @var false|array Records table, required by orders, verification, webhooks and offline payments. Example:
     *                  `['connection' => 'db', 'tableName' => '{{%payment_records}}']`.
     */
    public false|array $records = false;

    private LoggerInterface|null $_logger = null;

    private RecordStoreInterface|null $_records = null;

    public function init()
    {
        parent::init();
        if (count($this->providers) === 0) {
            throw new InvalidConfigException('Property "providers" is mandatory for payment component.');
        }

        if ($this->logging !== false && $this->_logger === null) {
            if (empty($this->logging['connection'])) {
                throw new InvalidConfigException('For logging, you must have to provide db connection.');
            }
            if (empty($this->logging['class'])) {
                $this->logging['class'] = Logger::class;
            }
            $this->_logger = \Yii::createObject($this->logging);
        }

        if ($this->records !== false && $this->_records === null) {
            $this->records['class'] ??= RecordStore::class;
            $this->_records = \Yii::createObject($this->records);
        }
    }

    /**
     * Legacy: fetches a payment by id from the provider and describes it.
     *
     * @param array<string,string|null> $apiCredentials Replace the configured `apiKey` and `apiSecret` for this call
     *                                                  (an organisation's own merchant account).
     * @throws BadRequest When the gateway reports the payment failed.
     */
    public function process(string $gatewayName, string $paymentReference, array $apiCredentials = []): Response
    {
        $selectedProvider = $this->provider($gatewayName, $apiCredentials);
        if (!$selectedProvider instanceof ProviderInterface) {
            throw new UnsupportedOperation("Provider \"$gatewayName\" cannot fetch payments by id.");
        }

        try {
            $response = $selectedProvider->process($paymentReference);
            $this->logResponse($response);
            return $response;
        } catch (BadRequest $e) {
            $response = $e->getResponse();
            if ($response === null) {
                throw $e;
            }
            $this->logResponse($response);
            throw new BadRequest((string) $response->getError(), $e->getCode(), $e, $response);
        }
    }

    /**
     * Opens an order on the provider and saves it as `created`.
     *
     * @param array<string,string|null> $apiCredentials See {@see process()}.
     */
    public function createOrder(string $gatewayName, OrderRequest $request, array $apiCredentials = []): Order
    {
        $records = $this->recordStore();
        $provider = $this->provider($gatewayName, $apiCredentials);
        if (!$provider instanceof OrderProviderInterface) {
            throw new UnsupportedOperation("Provider \"$gatewayName\" cannot create orders.");
        }

        if ($provider instanceof AvailabilityInterface) {
            if ($request->country !== null && !$provider->supportsCountry($request->country)) {
                throw new ProviderNotAvailable("Provider \"$gatewayName\" is not available in {$request->country}.");
            }
            if (!$provider->supportsCurrency($request->currency)) {
                throw new ProviderNotAvailable("Provider \"$gatewayName\" does not take {$request->currency}.");
            }
        }

        $order = $provider->createOrder($request)->withProvider($gatewayName);
        $records->create($gatewayName, $order->orderRef, $order->amount, $order->currency, $request->meta);

        return $order;
    }

    /**
     * Checks what the browser reports after paying and records the payment.
     *
     * Never trusts the browser's amounts: the signature is verified, the payment is fetched from the gateway, and its
     * amount and currency must equal the saved order. A second call for the same payment returns a response whose
     * {@see Response::isReplay()} is true: do not apply your business effect again.
     *
     * @param array<string,mixed> $payload What the browser posted back.
     * @param array<string,string|null> $apiCredentials See {@see process()}.
     * @throws InvalidSignature When the signature is wrong.
     * @throws UnknownOrder When no saved order matches.
     * @throws PaymentMismatch When the paid amount or currency differs from the order.
     * @throws DuplicateReference When the payment already belongs to another order.
     * @throws OrderAlreadyPaid When the order was paid with a different payment.
     */
    public function verifyReturn(string $gatewayName, array $payload, array $apiCredentials = []): Response
    {
        $records = $this->recordStore();
        $provider = $this->provider($gatewayName, $apiCredentials);
        if (!$provider instanceof ReturnVerifierInterface) {
            throw new UnsupportedOperation("Provider \"$gatewayName\" cannot verify a browser return.");
        }

        $response = $provider->verifyReturn($payload);
        $this->logResponse($response);
        $this->settle($gatewayName, $response, $records);

        return $response;
    }

    /**
     * Asks the gateway whether an order has been paid, for the case where neither the browser nor a webhook told us
     * (the customer closed the page after paying). Applies a captured payment exactly as {@see verifyReturn()} does,
     * so it is safe to run repeatedly and alongside the browser and webhook.
     *
     * @param array<string,string|null> $apiCredentials See {@see process()}.
     * @return Response|null SUCCESS (check {@see Response::isReplay()}), PENDING, or null when nobody has paid yet.
     * @throws UnknownOrder When no saved order matches.
     * @throws PaymentMismatch When the paid amount or currency differs from the order.
     * @throws DuplicateReference When the payment already belongs to another order.
     * @throws OrderAlreadyPaid When the order was paid with a different payment.
     * @throws UnsupportedOperation When the provider cannot look up an order.
     */
    public function reconcileOrder(string $gatewayName, string $orderRef, array $apiCredentials = []): ?Response
    {
        $records = $this->recordStore();
        $provider = $this->provider($gatewayName, $apiCredentials);
        if (!$provider instanceof ReconcilerInterface) {
            throw new UnsupportedOperation("Provider \"$gatewayName\" cannot look up an order.");
        }
        if ($records->findByOrder($gatewayName, $orderRef) === null) {
            throw new UnknownOrder("Order \"$orderRef\" is not known.");
        }

        $response = $provider->reconcileOrder($orderRef);
        if ($response !== null) {
            $this->logResponse($response);
            $this->settle($gatewayName, $response, $records);
        }

        return $response;
    }

    /**
     * Saves what a verified gateway response says about an order: a captured payment marks it paid once, a failed one
     * is recorded, a pending one changes nothing.
     *
     * @throws UnknownOrder
     * @throws PaymentMismatch
     * @throws DuplicateReference
     * @throws OrderAlreadyPaid
     */
    private function settle(string $gatewayName, Response $response, RecordStoreInterface $records): void
    {
        $orderRef = (string) $response->getOrderId();
        $record = $records->findByOrder($gatewayName, $orderRef);
        if ($record === null) {
            throw new UnknownOrder("Order \"$orderRef\" is not known.");
        }

        if ($response->getStatus() === Status::SUCCESS->value) {
            $this->assertSameMoney($record, (int) round($response->getAmount()), (string) $response->getCurrency());
            $isNew = $records->markPaid(
                $gatewayName,
                $orderRef,
                $response->getPaymentId(),
                (int) round($response->getAmount()),
                $response->getMethod(),
                $response->getRaw(),
                new \DateTimeImmutable('now', new \DateTimeZone('UTC'))
            );
            $response->setReplay(!$isNew);
        } elseif ($response->getStatus() === Status::FAILED->value) {
            $records->markFailed($gatewayName, $orderRef, $response->getPaymentId(), $response->getRaw());
        }
    }

    /**
     * Verifies and applies one webhook.
     *
     * Throws only when the request itself is not acceptable (bad signature or body): answer 4xx then. For every other
     * case it returns the event with its {@see PaymentEvent::$outcome}: answer 2xx always, and run your business effect
     * only for {@see Outcome::APPLIED}. Events may arrive twice and out of order; replays and a `failed` after a `paid`
     * are harmless.
     *
     * @param string $rawBody The request body exactly as received (`file_get_contents('php://input')`).
     * @param array<string,string|string[]> $headers The request headers.
     * @param array<string,string|null> $apiCredentials May carry `webhookSecret` (an organisation's own account).
     * @throws InvalidSignature
     * @throws InvalidWebhook
     */
    public function handleWebhook(string $gatewayName, string $rawBody, array $headers, array $apiCredentials = []): PaymentEvent
    {
        $records = $this->recordStore();
        $provider = $this->provider($gatewayName, $apiCredentials);
        if (!$provider instanceof WebhookProviderInterface) {
            throw new UnsupportedOperation("Provider \"$gatewayName\" does not receive webhooks.");
        }

        try {
            $event = $provider->parseWebhook($rawBody, $headers)->withProvider($gatewayName);
        } catch (InvalidSignature | InvalidWebhook $e) {
            $this->log([
                'payment_id' => 'rejected',
                'currency' => 'N/A',
                'status' => 'REJECTED',
                'provider' => get_class($provider),
                'raw' => json_encode(['reason' => $e->getMessage(), 'body' => substr($rawBody, 0, 4000)]),
            ]);
            throw $e;
        }

        $event = $event->withOutcome($this->applyEvent($gatewayName, $event, $records));

        $this->log([
            'payment_id' => substr($event->paymentId ?? $event->eventId ?? 'unknown', 0, 40),
            'amount' => $event->amount,
            'currency' => $event->currency ?? 'N/A',
            'status' => $event->outcome->value,
            'provider' => get_class($provider),
            'raw' => json_encode([
                'event' => $event->eventName,
                'event_id' => $event->eventId,
                'type' => $event->type->value,
                'outcome' => $event->outcome->value,
                'payload' => $event->raw,
            ]),
        ]);

        return $event;
    }

    /**
     * Records money received outside any gateway against an order made with {@see createOrder()} on an offline provider.
     * The amount may differ from the order's; both are kept. A second call with the same reference for the same order
     * is a replay; the same reference for another order is refused.
     *
     * @throws UnknownOrder When the order does not exist.
     * @throws DuplicateReference When the reference belongs to another order.
     * @throws OrderAlreadyPaid When the order was paid with a different reference.
     */
    public function recordPayment(string $gatewayName, OfflinePayment $payment): Response
    {
        $records = $this->recordStore();
        $provider = $this->provider($gatewayName);
        if (!$provider instanceof OfflineProviderInterface) {
            throw new UnsupportedOperation("Provider \"$gatewayName\" does not record offline payments.");
        }

        $record = $records->findByOrder($gatewayName, $payment->orderRef);
        if ($record === null) {
            throw new UnknownOrder("Order \"{$payment->orderRef}\" is not known.");
        }

        $response = $provider->recordPayment($payment);
        $response->setCurrency($record->currency);
        $isNew = $records->markPaid(
            $gatewayName,
            $payment->orderRef,
            $payment->reference,
            $payment->amount,
            $payment->method,
            $response->getRaw(),
            $payment->receivedAt
        );
        $response->setReplay(!$isNew);
        $this->logResponse($response);

        return $response;
    }

    /**
     * Names of the providers that may be offered for a country, in configuration order (the first is the default).
     *
     * @param string $country ISO 3166-1 alpha-2 code of the payer's organisation.
     * @param string $capability Interface a provider must implement. The default lists everything that can open an
     *                           order; pass {@see ReturnVerifierInterface} for online gateways a customer can choose
     *                           (an offline provider such as `manual` does not implement it).
     * @param string|null $currency When given, the provider must also take this currency.
     * @return string[]
     */
    public function availableProviders(string $country, string $capability = OrderProviderInterface::class, ?string $currency = null): array
    {
        $names = [];
        foreach (array_keys($this->providers) as $name) {
            $provider = $this->provider((string) $name);
            if (!$provider instanceof $capability) {
                continue;
            }
            if (
                $provider instanceof AvailabilityInterface
                && (!$provider->supportsCountry($country) || ($currency !== null && !$provider->supportsCurrency($currency)))
            ) {
                continue;
            }
            $names[] = (string) $name;
        }
        return $names;
    }

    /**
     * Finds a saved order.
     */
    public function findRecord(string $gatewayName, string $orderRef): ?Record
    {
        return $this->recordStore()->findByOrder($gatewayName, $orderRef);
    }

    public function getLogger(): LoggerInterface|false
    {
        if ($this->_logger instanceof LoggerInterface) {
            return $this->_logger;
        }
        return false;
    }

    /**
     * @return RecordStoreInterface|false False when the `records` setting is not configured.
     */
    public function getRecordStore(): RecordStoreInterface|false
    {
        return $this->_records ?? false;
    }

    private function recordStore(): RecordStoreInterface
    {
        if ($this->_records === null) {
            throw new InvalidConfigException('Setting "records" is required for orders, verification, webhooks and offline payments.');
        }
        return $this->_records;
    }

    /**
     * Builds a provider from its config and applies per-call credentials.
     *
     * @param array<string,string|null> $apiCredentials `apiKey` and `apiSecret` together, and/or `webhookSecret`.
     * @throws ProviderNotFound
     * @throws InvalidProviderConfig
     */
    private function provider(string $gatewayName, array $apiCredentials = []): object
    {
        if (!isset($this->providers[$gatewayName])) {
            throw new ProviderNotFound("Payment gatway \"$gatewayName\" does not exist in providers settings.");
        }

        $provider = \Yii::createObject($this->providers[$gatewayName]);

        if (count($apiCredentials)) {
            $hasApi = array_key_exists('apiKey', $apiCredentials) || array_key_exists('apiSecret', $apiCredentials);
            if ($hasApi && !(isset($apiCredentials['apiKey']) && isset($apiCredentials['apiSecret']))) {
                throw new InvalidProviderConfig('Credentials apiKey & apiSecret are required.');
            }
            if (!$hasApi && !array_key_exists('webhookSecret', $apiCredentials)) {
                throw new InvalidProviderConfig('Credentials apiKey & apiSecret are required.');
            }
            if ($hasApi) {
                $provider->apiKey = $apiCredentials['apiKey'];
                $provider->apiSecret = $apiCredentials['apiSecret'];
            }
            if (array_key_exists('webhookSecret', $apiCredentials)) {
                $provider->webhookSecret = $apiCredentials['webhookSecret'];
            }
        }

        return $provider;
    }

    /**
     * Moves the record according to the event and says what happened. Never throws for business conditions.
     */
    private function applyEvent(string $gatewayName, PaymentEvent $event, RecordStoreInterface $records): Outcome
    {
        try {
            switch ($event->type) {
                case EventType::PAID:
                    $record = $event->orderId === null ? null : $records->findByOrder($gatewayName, $event->orderId);
                    if ($record === null || $event->paymentId === null) {
                        return Outcome::UNKNOWN_ORDER;
                    }
                    if ($record->amount !== $event->amount || $record->currency !== $event->currency) {
                        return Outcome::MISMATCH;
                    }
                    return $records->markPaid(
                        $gatewayName,
                        $record->orderRef,
                        $event->paymentId,
                        $event->amount,
                        $event->method,
                        $event->raw,
                        new \DateTimeImmutable('now', new \DateTimeZone('UTC'))
                    ) ? Outcome::APPLIED : Outcome::REPLAY;

                case EventType::FAILED:
                    $record = $event->orderId === null ? null : $records->findByOrder($gatewayName, $event->orderId);
                    if ($record === null) {
                        return Outcome::UNKNOWN_ORDER;
                    }
                    return $records->markFailed($gatewayName, $record->orderRef, $event->paymentId, $event->raw)
                        ? Outcome::APPLIED
                        : Outcome::IGNORED;

                case EventType::REFUNDED:
                    if ($event->paymentId === null) {
                        return Outcome::UNKNOWN_ORDER;
                    }
                    return $records->markRefunded($gatewayName, $event->paymentId, $event->raw)
                        ? Outcome::APPLIED
                        : Outcome::REPLAY;

                default:
                    return Outcome::IGNORED;
            }
        } catch (UnknownOrder) {
            return Outcome::UNKNOWN_ORDER;
        } catch (DuplicateReference | OrderAlreadyPaid) {
            return Outcome::MISMATCH;
        }
    }

    /**
     * @throws PaymentMismatch
     */
    private function assertSameMoney(Record $record, int $amount, string $currency): void
    {
        if ($record->amount !== $amount || $record->currency !== $currency) {
            throw new PaymentMismatch(
                "Order \"{$record->orderRef}\" expects {$record->amount} {$record->currency}, the gateway reports {$amount} {$currency}."
            );
        }
    }

    private function logResponse(Response $response): void
    {
        $this->log([
            'payment_id' => $response->getPaymentId(),
            'phone' => $response->getContactPhone(),
            'email' => $response->getContactEmail(),
            'amount' => $response->getAmount(),
            'currency' => $response->getCurrency() ?? 'N/A',
            'status' => $response->getStatus(),
            'provider' => $response->getProvider(),
            'raw' => $response->getEncodedRaw(),
        ]);
    }

    /**
     * @param array<string,mixed> $data
     */
    private function log(array $data): void
    {
        if ($this->_logger instanceof LoggerInterface) {
            $this->_logger->setRecord($data);
        }
    }
}
