<?php

namespace App\Libraries\Payments;

use Config\Payments;
use InvalidArgumentException;

/**
 * Resolves payment gateways by name from Config\Payments. Adding a gateway
 * means implementing PaymentGatewayInterface and registering it in
 * Config\Payments::$gateways.
 */
class PaymentManager
{
    /**
     * @var array<string, PaymentGatewayInterface>
     */
    private array $instances = [];

    /**
     * @param array<string, PaymentGatewayInterface> $gateways Pre-built instances (used by tests)
     */
    public function __construct(private readonly Payments $config, array $gateways = [])
    {
        foreach ($gateways as $name => $gateway) {
            $this->instances[$name] = $gateway;
        }
    }

    /**
     * The gateway new checkouts use.
     */
    public function default(): PaymentGatewayInterface
    {
        return $this->gateway($this->config->defaultGateway);
    }

    public function gateway(string $name): PaymentGatewayInterface
    {
        if (isset($this->instances[$name])) {
            return $this->instances[$name];
        }

        $class = $this->config->gateways[$name] ?? null;

        if ($class === null || ! is_subclass_of($class, PaymentGatewayInterface::class)) {
            throw new InvalidArgumentException("Unknown payment gateway \"{$name}\".");
        }

        return $this->instances[$name] = new $class($this->config);
    }

    public function has(string $name): bool
    {
        return isset($this->instances[$name]) || isset($this->config->gateways[$name]);
    }

    /**
     * True when online checkout can be offered.
     */
    public function checkoutAvailable(): bool
    {
        try {
            $settings = service('siteSettings');

            if (! $settings->gatewayCheckoutEnabled() || ! $settings->studentLoginEnabled()) {
                return false;
            }
        } catch (\Throwable) {
            // Fall back to gateway configuration check if services are unavailable.
        }

        return $this->default()->isConfigured();
    }
}
