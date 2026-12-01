<?php

declare(strict_types = 1);

namespace Flute\Core\Composer;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Vendor backup/restore and composer.json/composer.lock rollback state.
 */
class WorkspaceBackup
{
    public function __construct(
        private string $workingDir,
    ) {
    }

    public function createVendorBackupIfEnabled(): ?array
    {
        if (!config('app.create_backup') || !config('app.backup_vendor_on_composer')) {
            return null;
        }

        $vendorDir = $this->workingDir . '/vendor';
        if (!is_dir($vendorDir)) {
            return null;
        }

        $backupDir = storage_path('backup/vendor/' . date('Y-m-d-His') . '-' . bin2hex(random_bytes(4)));
        $vendorBackupDir = $backupDir . '/vendor';

        if (!is_dir($vendorBackupDir)) {
            @mkdir($vendorBackupDir, 0o775, true);
        }

        $this->copyDirectory($vendorDir, $vendorBackupDir);
        $this->pruneVendorBackups(3);

        return [
            'dir' => $backupDir,
            'path' => $vendorBackupDir,
        ];
    }

    public function restoreVendorBackup(string $backupVendorDir): string
    {
        $vendorDir = $this->workingDir . '/vendor';

        if (!is_dir($backupVendorDir) || !is_file($backupVendorDir . '/autoload.php')) {
            return 'backup missing';
        }

        $this->clearDirectoryContents($vendorDir);

        if (!is_dir($vendorDir)) {
            @mkdir($vendorDir, 0o775, true);
        }

        $this->copyDirectory($backupVendorDir, $vendorDir);

        if (!is_file($vendorDir . '/autoload.php')) {
            return 'restore incomplete';
        }

        return 'vendor restored';
    }

    public function clearDirectoryContents(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $items = @scandir($directory);
        if (!is_array($items)) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $directory . '/' . $item;

            // A symlinked package (a path repository) is unlinked, never followed into its source.
            if (is_dir($path) && !is_link($path)) {
                $this->removeDirectory($path);

                continue;
            }

            @unlink($path);
        }
    }

    private function pruneVendorBackups(int $keep): void
    {
        $base = storage_path('backup/vendor');
        if (!is_dir($base)) {
            return;
        }

        $dirs = [];
        $items = @scandir($base);
        if (!is_array($items)) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $full = $base . '/' . $item;
            if (is_dir($full)) {
                $dirs[] = $full;
            }
        }

        usort($dirs, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));

        $toDelete = array_slice($dirs, $keep);
        foreach ($toDelete as $dir) {
            $this->removeDirectory($dir);
        }
    }

    public function copyDirectory(string $source, string $destination): void
    {
        $source = rtrim($source, '/');
        $destination = rtrim($destination, '/');

        if (!is_dir($destination)) {
            @mkdir($destination, 0o775, true);
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($iterator as $item) {
            $relative = substr(
                str_replace('\\', '/', $item->getPathname()),
                strlen(str_replace('\\', '/', $source)) + 1,
            );
            $target = $destination . '/' . $relative;

            if ($item->isDir()) {
                if (!is_dir($target)) {
                    @mkdir($target, 0o775, true);
                }

                continue;
            }

            $targetDir = dirname($target);
            if (!is_dir($targetDir)) {
                @mkdir($targetDir, 0o775, true);
            }

            @copy($item->getPathname(), $target);
        }
    }

    /**
     * @return array{dir:string,composer_json:?string,composer_lock:?string,composer_lock_existed:bool}
     */
    public function createRollbackState(): array
    {
        $backupDir = storage_path('backup/composer/' . date('Y-m-d-His') . '-' . bin2hex(random_bytes(4)));

        if (!is_dir($backupDir)) {
            @mkdir($backupDir, 0o775, true);
        }

        $composerJson = $this->workingDir . '/composer.json';
        $composerLock = $this->workingDir . '/composer.lock';

        $composerJsonBackup = null;
        $composerLockBackup = null;
        $composerLockExisted = is_file($composerLock);

        if (is_file($composerJson)) {
            $composerJsonBackup = $backupDir . '/composer.json';
            @copy($composerJson, $composerJsonBackup);
        }

        if ($composerLockExisted) {
            $composerLockBackup = $backupDir . '/composer.lock';
            @copy($composerLock, $composerLockBackup);
        }

        return [
            'dir' => $backupDir,
            'composer_json' => $composerJsonBackup,
            'composer_lock' => $composerLockBackup,
            'composer_lock_existed' => $composerLockExisted,
        ];
    }

    public function restoreRollbackState(array $rollback): ?string
    {
        $messages = [];

        if (!empty($rollback['composer_json']) && is_file($rollback['composer_json'])) {
            $ok = @copy($rollback['composer_json'], $this->workingDir . '/composer.json');
            $messages[] = $ok ? 'composer.json restored' : 'composer.json restore failed';
        }

        if (!empty($rollback['composer_lock']) && is_file($rollback['composer_lock'])) {
            $ok = @copy($rollback['composer_lock'], $this->workingDir . '/composer.lock');
            $messages[] = $ok ? 'composer.lock restored' : 'composer.lock restore failed';
        } elseif (( $rollback['composer_lock_existed'] ?? true ) === false) {
            $path = $this->workingDir . '/composer.lock';
            if (is_file($path)) {
                $ok = @unlink($path);
                $messages[] = $ok ? 'composer.lock removed' : 'composer.lock remove failed';
            }
        }

        if ($messages === []) {
            return null;
        }

        return implode(', ', $messages);
    }

    public function cleanupRollbackState(array $rollback): void
    {
        $dir = $rollback['dir'] ?? null;
        if (!is_string($dir) || $dir === '' || !is_dir($dir)) {
            return;
        }

        $this->removeDirectory($dir);
    }

    public function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $items = @scandir($directory);
        if (!is_array($items)) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $directory . '/' . $item;

            // A symlinked package (a path repository) is unlinked, never followed into its source.
            if (is_dir($path) && !is_link($path)) {
                $this->removeDirectory($path);

                continue;
            }

            @unlink($path);
        }

        @rmdir($directory);
    }
}
