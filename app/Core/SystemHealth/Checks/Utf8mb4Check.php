<?php

declare(strict_types = 1);

namespace Flute\Core\SystemHealth\Checks;

use Throwable;

final class Utf8mb4Check
{
    public function run(): void
    {
        try {
            $database = db();
            $prefix = (string) $database->getPrefix();

            $rows = $database->query("SELECT TABLE_NAME
                 FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME LIKE ?
                   AND TABLE_COLLATION NOT LIKE 'utf8mb4%'", [
                addcslashes($prefix, '%_\\') . '%',
            ])->fetchAll();

            if ($rows === []) {
                return;
            }

            $tables = array_map(static fn(array $row): string => (string) $row['TABLE_NAME'], $rows);

            logs('database')->warning(
                'System health: tables not using utf8mb4: '
                . implode(', ', $tables)
                . '. Convert manually: ALTER TABLE `<name>` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci.',
            );
        } catch (Throwable $e) {
            logs('database')->debug('Utf8mb4Check skipped: ' . $e->getMessage());
        }
    }
}
