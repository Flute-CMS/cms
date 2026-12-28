<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Support;

use Cycle\Database\DatabaseInterface;
use Throwable;

/**
 * A hosting database is often created as latin1, and every table made in it refuses Cyrillic, Georgian or an emoji (error 1366).
 */
final class TableCharset
{
    private const TARGET = 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';

    /** Makes utf8mb4 the default of a non-Unicode database and converts the site's tables already built in the old charset. */
    public static function repair(DatabaseInterface $database): void
    {
        $prefix = $database->getPrefix();

        if ($database->getType() !== 'MySQL') {
            return;
        }

        $default = (string) $database->query('SELECT @@character_set_database')->fetchColumn();
        if (!str_starts_with($default, 'utf8')) {
            self::attempt($database, 'ALTER DATABASE ' . self::TARGET);
        }

        // Without a prefix the tables of a game plugin in the same database cannot be told from the site's.
        if ($prefix === '') {
            return;
        }

        $tables = $database->query("SELECT TABLE_NAME AS name FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
                   AND TABLE_NAME LIKE ? AND TABLE_COLLATION NOT LIKE 'utf8%'", [
            addcslashes($prefix, '%_\\') . '%',
        ])->fetchAll();

        foreach ($tables as $table) {
            $name = str_replace('`', '``', (string) $table['name']);
            self::attempt($database, "ALTER TABLE `{$name}` CONVERT TO " . self::TARGET);
        }
    }

    /** @param non-empty-string $statement */
    private static function attempt(DatabaseInterface $database, string $statement): void
    {
        try {
            $database->execute($statement);
        } catch (Throwable $e) {
            logs('database')->warning('Charset not changed, run it by hand: ' . $statement . '. ' . $e->getMessage());
        }
    }
}
