<?php

declare(strict_types = 1);

namespace Flute\Core\Runtime;

/**
 * Whether an engine update holds the site. A long-running loop (a queue worker, a module daemon) leaves when it
 * does: code it has not loaded yet is being swapped, and the database is being dumped and migrated.
 * Reads the journal itself, so it needs nothing the update renames.
 */
final class UpdateGate
{
    public const APPLYING = ['switch', 'migrate', 'verify', 'finish', 'rollback'];

    public const HOLDING = ['switch', 'migrate', 'verify', 'finish', 'rollback', 'stuck'];

    public const JOURNAL = 'storage/app/update/journal.json';

    public static function isApplying(?string $basePath = null): bool
    {
        $basePath ??= defined('BASE_PATH') ? (string) \BASE_PATH : dirname(__DIR__, 3);
        $raw = @file_get_contents(rtrim($basePath, '/\\') . '/' . self::JOURNAL);
        $journal = is_string($raw) ? json_decode($raw, true) : null;

        return (
            is_array($journal)
            && ( $journal['format'] ?? null ) === 1
            && in_array($journal['phase'] ?? null, self::HOLDING, true)
        );
    }
}
