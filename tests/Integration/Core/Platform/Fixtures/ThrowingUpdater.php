<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Platform\Fixtures;

final class ThrowingUpdater
{
    public function install(): never
    {
        throw new \RuntimeException('Disk is full');
    }
}
