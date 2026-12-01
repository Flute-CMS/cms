<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Queue\Fixtures;

/** @internal Recording event-dispatcher double for DispatchDomainEventJobRehydrationTest. */
final class FakeDomainEventDispatcher
{
    public static ?object $dispatched = null;

    public function dispatch(object $event, string $name): void
    {
        self::$dispatched = $event;
    }
}
