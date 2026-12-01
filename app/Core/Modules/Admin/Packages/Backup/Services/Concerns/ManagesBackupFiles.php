<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Backup\Services\Concerns;

use Exception;

/**
 * Backups as files on disk: where one lives, deleting it, the total size, and what can still be backed up.
 */
trait ManagesBackupFiles
{
    public function deleteBackup(string $filename, bool $isDirectory = false): bool
    {
        $cleanName = str_replace(["\0", "\\"], ['', '/'], $filename);
        $cleanName = trim($cleanName, '/');

        if ($cleanName === '' || str_contains($cleanName, '..')) {
            throw new Exception(__('admin-backup.errors.backup_not_found'));
        }

        $safeName = $isDirectory ? $cleanName : basename($cleanName);

        $path = $this->backupPath . '/' . $safeName;
        $realPath = realpath($path);
        $realBackup = realpath($this->backupPath);

        if (!$realPath || !$realBackup || !str_starts_with($realPath, $realBackup . DIRECTORY_SEPARATOR)) {
            throw new Exception(__('admin-backup.errors.backup_not_found'));
        }

        if ($isDirectory) {
            if (!is_dir($realPath)) {
                throw new Exception(__('admin-backup.errors.backup_not_found'));
            }

            $deleted = $this->archiver()->deleteDirectory($realPath);
            if ($deleted) {
                $this->audit('admin.backup.deleted', $filename, ['is_directory' => true]);
            }

            return $deleted;
        }

        if (!is_file($realPath)) {
            throw new Exception(__('admin-backup.errors.backup_not_found'));
        }

        $deleted = unlink($realPath);
        if ($deleted) {
            $this->audit('admin.backup.deleted', $filename, ['is_directory' => false]);
        }

        return $deleted;
    }

    public function getBackupPath(string $filename): string
    {
        $safeName = basename(str_replace(["\0", "\\"], ['', '/'], $filename));
        if ($safeName === '' || str_contains($safeName, '..') || !str_ends_with(strtolower($safeName), '.zip')) {
            throw new Exception(__('admin-backup.errors.backup_not_found'));
        }

        $path = $this->backupPath . '/' . $safeName;

        $realPath = realpath($path);
        $realBackup = realpath($this->backupPath);

        if (
            !$realPath
            || !$realBackup
            || !is_file($realPath)
            || !str_starts_with($realPath, $realBackup . DIRECTORY_SEPARATOR)
        ) {
            throw new Exception(__('admin-backup.errors.backup_not_found'));
        }

        return $realPath;
    }

    public function getAvailableModules(): array
    {
        return $this->moduleManager->getModules()->toArray();
    }

    public function getAvailableThemes(): array
    {
        $themesPath = path('app/Themes');
        $themes = [];

        if (!is_dir($themesPath)) {
            return $themes;
        }

        $dirs = glob($themesPath . '/*', GLOB_ONLYDIR) ?: [];
        foreach ($dirs as $dir) {
            $key = basename($dir);
            $themeJson = $dir . '/theme.json';

            $name = $key;
            if (file_exists($themeJson)) {
                $data = json_decode(file_get_contents($themeJson) ?: '{}', true);
                $name = $data['name'] ?? $key;
            }

            $themes[] = [
                'key' => $key,
                'name' => $name,
            ];
        }

        return $themes;
    }

    /**
     * @param array<int, array<string, mixed>>|null $backups the list already read by the caller
     */
    public function getTotalBackupSize(?array $backups = null): string
    {
        $backups ??= $this->getBackups();

        return $this->archiver()->formatBytes((int) array_sum(array_column($backups, 'size')));
    }
}
