<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Support;

use Cycle\Database\DatabaseInterface;
use Cycle\Database\Injection\Fragment;

/**
 * A JSON column as text for LIKE: PostgreSQL has no LIKE on `json`, MySQL and SQLite compare it as text already.
 */
final class JsonText
{
    public static function column(DatabaseInterface $db, string $column): string|Fragment
    {
        return $db->getDriver()->getType() === 'Postgres'
            ? new Fragment('CAST("' . str_replace('"', '""', $column) . '" AS TEXT)')
            : $column;
    }
}
