<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Backup\Services;

use Exception;

/**
 * Backup filename / directory-name parsing helpers.
 */
class BackupFilenameParser
{
    public function generateBackupFilename(string $type, string $name): string
    {
        $date = date('Y-m-d_H-i-s');

        return "{$type}_{$name}_{$date}.zip";
    }

    public function parseBackupFilename(string $filename): array
    {
        // type_name_Y-m-d_H-i-s.zip; the name itself may hold underscores.
        $filename = str_replace('.zip', '', $filename);
        $parts = explode('_', $filename);

        $type = $parts[0] ?? 'unknown';
        $nameParts = count($parts) > 4 ? array_slice($parts, 1, -2) : array_slice($parts, 1, 1);
        $name = $nameParts === [] ? 'unknown' : implode('_', $nameParts);

        $dateStr = implode('_', array_slice($parts, 1 + max(count($nameParts), 1)));
        $date = strtotime(str_replace(['_', '-'], [' ', ':'], $dateStr)) ?: time();

        return [
            'type' => $type,
            'name' => $name,
            'date' => $date,
        ];
    }

    public function mapSubDirToType(string $subDir): string
    {
        return match ($subDir) {
            'modules' => 'module',
            'themes' => 'theme',
            'vendor' => 'vendor',
            'composer' => 'composer',
            default => $subDir,
        };
    }

    public function extractNameFromDirBackup(string $dirName): string
    {
        // Format: ModuleName-2024-01-01-123456 or just ModuleName_2024-01-01_12-30-00
        $parts = preg_split('/[-_](?=\d{4}[-_])/', $dirName, 2);

        return $parts[0] ?? $dirName;
    }

    public function extractDateFromDirBackup(string $dirName, string $path): int
    {
        if (preg_match('/(\d{4})[-_](\d{2})[-_](\d{2})[-_](\d{2})[-_]?(\d{2})[-_]?(\d{2})/', $dirName, $m)) {
            $timestamp = strtotime("{$m[1]}-{$m[2]}-{$m[3]} {$m[4]}:{$m[5]}:{$m[6]}");
            if ($timestamp) {
                return $timestamp;
            }
        }

        return filemtime($path) ?: time();
    }

    public function assertSafeBackupName(string $name): void
    {
        if (!preg_match('/^[a-zA-Z0-9_\-]+$/', $name)) {
            throw new Exception(__('admin-backup.errors.backup_not_found'));
        }
    }
}
