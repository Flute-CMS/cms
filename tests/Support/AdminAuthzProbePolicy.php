<?php

declare(strict_types = 1);

namespace Flute\Tests\Support;

/** Policy covering only `update`, so other abilities exercise the no-policy branch. */
final class AdminAuthzProbePolicy
{
    public function update(mixed $actor, object $record): bool
    {
        return false;
    }
}
