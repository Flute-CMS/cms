<?php

declare(strict_types = 1);

namespace Flute\Tests\Support;

use Throwable;

/** Swappable stand-in for `payments()->processor()` in webhook controller tests. */
final class WebhookProcessorSpy
{
    public static ?Throwable $throw = null;

    public function processor(): self
    {
        return $this;
    }

    public function handlePayment(string $gateway): void
    {
        if (self::$throw !== null) {
            throw self::$throw;
        }
    }
}
