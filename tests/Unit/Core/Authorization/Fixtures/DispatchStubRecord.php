<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Authorization\Fixtures;

final class DispatchStubRecord
{
    public bool $allowed = false;

    public int|string|null $id = null;
}
