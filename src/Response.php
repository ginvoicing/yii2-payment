<?php

namespace yii\payment;

final class Response
{
    private array $_raw = [];
    private string $_paymentId;
    private float $_amount = 0;
    private null|string $_currency = null;
    private null|string $_contactEmail = null;
    private null|string $_contactPhone = null;
    private string $_provider;
    private string $_status;
    private string|null $_error = null;


    public function getRaw(): array
    {
        return $this->_raw;
    }

    public function getEncodedRaw(): string
    {
        return json_encode($this->_raw);
    }

    public function setRaw(array $raw): Response
    {
        $this->_raw = $raw;
        return $this;
    }

    public function getPaymentId(): string
    {
        return $this->_paymentId;
    }

    public function setPaymentId(string $paymentId): Response
    {
        $this->_paymentId = $paymentId;
        return $this;
    }

    public function getAmount(): float
    {
        return $this->_amount;
    }

    public function setAmount(float $amount): Response
    {
        $this->_amount = $amount;
        return $this;
    }

    public function getCurrency(): null|string
    {
        return $this->_currency;
    }

    public function setCurrency(null|string $currency): Response
    {
        $this->_currency = $currency;
        return $this;
    }

    public function getContactEmail(): null|string
    {
        return $this->_contactEmail;
    }

    public function setContactEmail(null|string $contactEmail): Response
    {
        $this->_contactEmail = $contactEmail;
        return $this;
    }

    public function getContactPhone(): null|string
    {
        return $this->_contactPhone;
    }

    public function setContactPhone(null|string $contactPhone): Response
    {
        $this->_contactPhone = $contactPhone;
        return $this;
    }

    public function setProvider(string $provider): Response
    {
        $this->_provider = $provider;
        return $this;
    }

    public function getProvider(): string
    {
        return $this->_provider;
    }

    public function setStatus(string $status): Response
    {
        $this->_status = $status;
        return $this;
    }

    public function getStatus(): string
    {
        return $this->_status;
    }

    public function setError(string $error): Response
    {
        $this->_error = $error;
        return $this;
    }

    public function getError(): string|null
    {
        return $this->_error;
    }

    /** @var string|null Gateway order id this payment belongs to. */
    private string|null $_orderId = null;

    /** @var string|null Payment method as the gateway names it (upi, card, bank_transfer ...). */
    private string|null $_method = null;

    /** @var bool True when this payment was already recorded as paid before this call. */
    private bool $_replay = false;

    public function getOrderId(): string|null
    {
        return $this->_orderId;
    }

    public function setOrderId(string|null $orderId): Response
    {
        $this->_orderId = $orderId;
        return $this;
    }

    public function getMethod(): string|null
    {
        return $this->_method;
    }

    public function setMethod(string|null $method): Response
    {
        $this->_method = $method;
        return $this;
    }

    /**
     * True when the same payment had already been recorded as paid: the caller must not apply its business effect
     * (upgrade, shipment ...) a second time.
     */
    public function isReplay(): bool
    {
        return $this->_replay;
    }

    public function setReplay(bool $replay): Response
    {
        $this->_replay = $replay;
        return $this;
    }
}
