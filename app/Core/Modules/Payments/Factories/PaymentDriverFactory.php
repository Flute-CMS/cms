<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Factories;

use Flute\Core\Modules\Payments\Contracts\PaymentDriverInterface;
use InvalidArgumentException;

class PaymentDriverFactory
{
    /** @var array<string, class-string<PaymentDriverInterface>> */
    protected array $drivers = [];

    public function register(string $key, string $driverClass): void
    {
        if (!is_subclass_of($driverClass, PaymentDriverInterface::class)) {
            throw new InvalidArgumentException('Driver class must implement PaymentDriverInterface.');
        }

        if (isset($this->drivers[$key])) {
            if ($this->drivers[$key] === $driverClass) {
                return;
            }

            throw new InvalidArgumentException("Driver [{$key}] already registered.");
        }

        $this->drivers[$key] = $driverClass;
    }

    public function make(string $key): PaymentDriverInterface
    {
        if (!isset($this->drivers[$key])) {
            throw new InvalidArgumentException("Payment driver [{$key}] not found.");
        }

        $driverClass = $this->drivers[$key];

        return new $driverClass();
    }

    public function getDrivers(): array
    {
        return $this->drivers;
    }

    public function hasDriver(string $key): bool
    {
        return isset($this->drivers[$key]);
    }
}
