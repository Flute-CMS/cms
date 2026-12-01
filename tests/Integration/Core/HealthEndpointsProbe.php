<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\SystemHealth\Contracts\HealthProbe;
use Flute\Core\SystemHealth\HealthResult;
use RuntimeException;

final class HealthEndpointsProbe implements HealthProbe
{
    /** @param HealthResult|null $result null = check() throws */
    public function __construct(
        private readonly string $key,
        private readonly ?HealthResult $result,
    ) {
    }

    public function key(): string
    {
        return $this->key;
    }

    public function check(): HealthResult
    {
        return $this->result ?? throw new RuntimeException('dsn with a secret');
    }
}
