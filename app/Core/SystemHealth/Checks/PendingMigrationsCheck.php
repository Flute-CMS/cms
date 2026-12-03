<?php

declare(strict_types = 1);

namespace Flute\Core\SystemHealth\Checks;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\MigrationLocator;
use Throwable;

/**
 * Check-only: reports unapplied migration files (core + installed modules).
 * Never applies anything — `php flute migrate` is the single apply-path.
 */
final class PendingMigrationsCheck
{
    public function run(): void
    {
        try {
            $db = app(DatabaseConnection::class);
            $directories = MigrationLocator::directories();
        } catch (Throwable $e) {
            logs('database')->debug('PendingMigrationsCheck skipped: ' . $e->getMessage());

            return;
        }

        foreach ($directories as $label => $directory) {
            try {
                $pending = $db->getPendingMigrations($directory);
            } catch (Throwable $e) {
                logs('database')->debug("PendingMigrationsCheck [{$label}] skipped: " . $e->getMessage());

                continue;
            }

            if ($pending !== []) {
                logs('database')->warning(sprintf(
                    'System health: %d pending migration(s) in [%s]: %s. Run `php flute migrate`.',
                    count($pending),
                    $label,
                    implode(', ', $pending),
                ));
            }
        }
    }
}
