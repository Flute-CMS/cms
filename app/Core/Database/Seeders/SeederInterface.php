<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Seeders;

/**
 * Synchronizes reference data (permissions, default roles, aliases) into the database.
 * Must be idempotent and non-destructive: running it twice is a no-op and it never deletes rows it did not create.
 */
interface SeederInterface
{
    public function run(): void;
}
