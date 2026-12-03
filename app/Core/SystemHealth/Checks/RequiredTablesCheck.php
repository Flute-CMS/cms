<?php

declare(strict_types = 1);

namespace Flute\Core\SystemHealth\Checks;

use Throwable;

/**
 * Check-only: reports infrastructure tables that are missing from the DB
 * (they are provisioned by migrations / the install baseline, never here).
 */
final class RequiredTablesCheck
{
    private const REQUIRED_TABLES = [
        'users',
        'roles',
        'permissions',
        'queue_jobs',
        'outbox_events',
        'audit_logs',
        'dead_letter_jobs',
    ];

    public function run(): void
    {
        try {
            $database = db();

            $missing = [];
            foreach (self::REQUIRED_TABLES as $table) {
                if (!$database->hasTable($table)) {
                    $missing[] = $table;
                }
            }

            if ($missing !== []) {
                logs('database')->warning(
                    'System health: missing required tables: ' . implode(', ', $missing) . '. Run `php flute migrate`.',
                );
            }
        } catch (Throwable $e) {
            logs('database')->debug('RequiredTablesCheck skipped: ' . $e->getMessage());
        }
    }
}
