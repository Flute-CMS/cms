<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Authorization\Fixtures;

use Flute\Core\Database\Entities\User;

final class DispatchStubPolicy
{
    public function edit(User $actor, object $record): bool
    {
        return $record instanceof DispatchStubRecord && $record->allowed;
    }
}
