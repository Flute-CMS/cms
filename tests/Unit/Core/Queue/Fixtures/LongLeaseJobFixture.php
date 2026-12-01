<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Queue\Fixtures;

/** A job that declares a lease longer than the queue default. */
final class LongLeaseJobFixture
{
    public const TIMEOUT = 3600;
}
