<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Factories;

use Flute\Admin\Packages\Server\Contracts\ModDriverInterface;
use InvalidArgumentException;

/**
 * Registry for module-supplied mod drivers; no raw JSON settings in admin.
 */
class ModDriverFactory
{
    /** @var array<string, class-string<ModDriverInterface>|ModDriverInterface> */
    protected array $drivers = [];

    public function register(string $key, string $driverClass): void
    {
        if (!is_subclass_of($driverClass, ModDriverInterface::class)) {
            throw new InvalidArgumentException('Driver class must implement ModDriverInterface.');
        }

        if (isset($this->drivers[$key])) {
            if ($this->drivers[$key] === $driverClass) {
                return;
            }

            throw new InvalidArgumentException("Driver [{$key}] already registered.");
        }

        $this->drivers[$key] = $driverClass;
    }

    public function registerInstance(string $key, ModDriverInterface $instance): void
    {
        $this->drivers[$key] = $instance;
    }

    public function make(string $key): ModDriverInterface
    {
        if (!isset($this->drivers[$key])) {
            throw new InvalidArgumentException("Mod driver [{$key}] not found.");
        }

        $driver = $this->drivers[$key];

        if ($driver instanceof ModDriverInterface) {
            return $driver;
        }

        return new $driver();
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
