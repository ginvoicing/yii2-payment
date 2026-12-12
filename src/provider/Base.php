<?php

namespace yii\payment\provider;

use yii\base\UnknownPropertyException;
use yii\payment\AvailabilityInterface;
use yii\payment\exceptions\InvalidProviderConfig;

/**
 * Common base of the providers: the credential settings and small helpers.
 */
abstract class Base implements AvailabilityInterface
{
    /** @var string|null API key id of the merchant account. */
    public ?string $apiKey = null;

    /** @var string|null API secret of the merchant account. Never logged, never sent to the browser. */
    public ?string $apiSecret = null;

    /** @var string|null Secret used to sign webhooks; set in the gateway's dashboard and different from the API secret. */
    public ?string $webhookSecret = null;

    /**
     * @var string[]|null ISO 3166-1 alpha-2 country codes this provider may be offered in (for example `['IN']`).
     *                    Null means everywhere.
     */
    public ?array $countries = null;

    /**
     * @var string[]|null ISO 4217 currency codes this provider may be used with. Null means the provider's own
     *                    default ({@see defaultCurrencies()}); set it to override that default for your account.
     */
    public ?array $currencies = null;

    protected array $_attributes = [];

    protected array $responseCodesMap = [];

    public function __construct(array $config = [])
    {
        $this->_attributes = $config;
    }

    public function __get(string $name): string
    {
        if (!isset($this->_attributes[$name])) {
            throw new UnknownPropertyException("\"{$name}\" is an invalid property.", 210419831);
        }
        return $this->_attributes[$name];
    }

    public function getResponseMessage(int $code): ?array
    {
        return $this->responseCodesMap[$code] ?? null;
    }

    public function getName(): string
    {
        return static::class;
    }

    /**
     * @throws InvalidProviderConfig When the API key or secret is missing.
     */
    protected function requireCredentials(): void
    {
        if ($this->apiKey === null || $this->apiKey === '' || $this->apiSecret === null || $this->apiSecret === '') {
            throw new InvalidProviderConfig('apiKey and apiSecret are required parameter of "' . static::class . '" provider.');
        }
    }

    /**
     * @throws InvalidProviderConfig When the webhook secret is missing.
     */
    protected function requireWebhookSecret(): string
    {
        if ($this->webhookSecret === null || $this->webhookSecret === '') {
            throw new InvalidProviderConfig('webhookSecret is required to verify webhooks of "' . static::class . '" provider.');
        }
        return $this->webhookSecret;
    }

    /**
     * Reads one request header whatever its case; returns the first value when several were sent.
     *
     * @param array<string,string|string[]> $headers
     */
    protected function header(array $headers, string $name): ?string
    {
        foreach ($headers as $key => $value) {
            if (strcasecmp((string) $key, $name) === 0) {
                $value = is_array($value) ? ($value[0] ?? null) : $value;
                return $value === null ? null : (string) $value;
            }
        }
        return null;
    }

    /**
     * Currencies this kind of provider supports out of the box; null means any. A provider class overrides this; an
     * application overrides it per account with the `currencies` setting.
     *
     * @return string[]|null
     */
    protected function defaultCurrencies(): ?array
    {
        return null;
    }

    /**
     * The currencies in force: the `currencies` setting, else the provider's default. Null means any.
     *
     * @return string[]|null Upper case codes.
     */
    public function getAllowedCurrencies(): ?array
    {
        $currencies = $this->currencies ?? $this->defaultCurrencies();
        return $currencies === null ? null : array_map('strtoupper', $currencies);
    }

    /** {@inheritdoc} */
    public function supportsCountry(string $country): bool
    {
        return $this->countries === null
            || in_array(strtoupper($country), array_map('strtoupper', $this->countries), true);
    }

    /** {@inheritdoc} */
    public function supportsCurrency(string $currency): bool
    {
        $allowed = $this->getAllowedCurrencies();
        return $allowed === null || in_array(strtoupper($currency), $allowed, true);
    }
}
