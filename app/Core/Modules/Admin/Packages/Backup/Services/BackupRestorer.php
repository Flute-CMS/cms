<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Backup\Services;

use Exception;
use Flute\Admin\Packages\Modules\Services\ModuleArchiveInstaller;
use Flute\Core\Modules\Auth\Services\OwnerRecovery;
use Flute\Core\ModulesManager\ModuleMigrator;
use Flute\Core\Support\FileUploader;
use ZipArchive;

/**
 * Restore logic for backups (ZIP archives and directory backups).
 */
class BackupRestorer
{
    public const DATABASE_ENTRY = 'database.sql';

    private const RESTORE_ZIP_MAX_ENTRIES = 50000;

    private const RESTORE_ZIP_MAX_TOTAL_SIZE = 1024 * 1024 * 1024;

    public function __construct(
        protected string $backupPath,
        protected BackupArchiver $archiver,
        protected BackupFilenameParser $filenames,
    ) {
    }

    public function restoreFromDirectory(string $relativePath): void
    {
        $relativePath = str_replace('\\', '/', $relativePath);
        $relativePath = trim($relativePath, '/');

        if (str_contains($relativePath, '..') || str_contains($relativePath, "\0")) {
            throw new Exception(__('admin-backup.errors.backup_not_found'));
        }

        $sourcePath = $this->backupPath . '/' . $relativePath;

        $realSourcePath = realpath($sourcePath);
        $realBackupPath = realpath($this->backupPath);

        if (
            $realSourcePath === false
            || $realBackupPath === false
            || !str_starts_with($realSourcePath, $realBackupPath . DIRECTORY_SEPARATOR)
        ) {
            throw new Exception(__('admin-backup.errors.backup_not_found'));
        }

        if (!is_dir($sourcePath)) {
            throw new Exception(__('admin-backup.errors.backup_not_found'));
        }

        $parts = explode('/', $relativePath);
        $type = $parts[0] ?? '';
        $dirName = $parts[1] ?? $parts[0];

        $destination = $this->getRestoreDestination($type, $dirName);

        if (!$destination) {
            throw new Exception(__('admin-backup.errors.cannot_determine_destination'));
        }

        // Copied over, a folder of another version would keep the files that version does not have.
        if (in_array($type, ['modules', 'themes'], true)) {
            $this->replaceDirectory(
                $destination,
                $this->backupPath . '/' . $type . '/' . basename($destination),
                fn(string $staging) => $this->archiver->copyDirectory(
                    $sourcePath,
                    $staging . '/' . basename($destination),
                ),
            );

            return;
        }

        $this->archiver->copyDirectory($sourcePath, $destination);
        $this->dropRecoveryProof($destination);
    }

    public function restoreFromZip(string $filename): void
    {
        $zipPath = $this->backupPath . '/' . basename($filename);

        if (!file_exists($zipPath)) {
            throw new Exception(__('admin-backup.errors.backup_not_found'));
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new Exception(__('admin-backup.errors.cannot_open_zip'));
        }

        $parts = $this->filenames->parseBackupFilename($filename);
        $type = $parts['type'];
        $name = $parts['name'];

        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $name)) {
            $zip->close();

            throw new Exception(__('admin-backup.errors.backup_not_found'));
        }

        $destination = match ($type) {
            'module' => path('app/Modules/' . $name),
            'theme' => path('app/Themes/' . $name),
            'modules' => path('app/Modules'),
            'themes' => path('app/Themes'),
            'cms', 'full' => path(''),
            default => throw new Exception(__('admin-backup.errors.unknown_backup_type')),
        };

        $zip->close();

        if (in_array($type, ['module', 'theme'], true)) {
            $this->replaceDirectoryFromZip(
                $zipPath,
                $destination,
                $this->backupPath . '/' . ( $type === 'theme' ? 'themes' : 'modules' ) . '/' . $name,
            );

            return;
        }

        $this->uploader()->safeExtractZip($zipPath, $destination, $this->restoreZipOptions());
        $this->dropRecoveryProof($destination);
    }

    protected function replaceDirectoryFromZip(string $zipPath, string $destination, string $backupBase): void
    {
        $this->replaceDirectory($destination, $backupBase, fn(string $staging) => $this->uploader()->safeExtractZip(
            $zipPath,
            $staging,
            $this->restoreZipOptions(),
        ));
    }

    /**
     * Staged beside the live folder so every move is a same-filesystem rename; the replaced folder goes to $backupBase.
     *
     * @param callable(string): mixed $fill puts the folder of the backup into the staging one
     */
    private function replaceDirectory(string $destination, string $backupBase, callable $fill): void
    {
        $id = bin2hex(random_bytes(6));
        $staging = dirname($destination) . '/.restore-' . $id;
        $previous = dirname($destination) . '/.old-' . $id;

        if (!@mkdir($staging, 0o755, true)) {
            throw new Exception(__('admin-backup.errors.restore_swap_failed'));
        }

        try {
            $fill($staging);

            $extracted = glob($staging . '/*', GLOB_ONLYDIR)[0] ?? null;
            if ($extracted === null) {
                throw new Exception(__('admin-backup.errors.backup_not_found'));
            }

            $hadLive = is_dir($destination);
            if ($hadLive) {
                ModuleMigrator::carryMigrations($destination, $extracted);
            }
            if ($hadLive && !$this->move($destination, $previous)) {
                throw new Exception(__('admin-backup.errors.restore_swap_failed'));
            }

            if (!$this->move($extracted, $destination)) {
                if ($hadLive) {
                    $this->move($previous, $destination);
                }

                throw new Exception(__('admin-backup.errors.restore_swap_failed'));
            }

            if ($hadLive) {
                ( new ModuleArchiveInstaller() )->keepReplaced($previous, $backupBase);
            }
        } finally {
            $this->archiver->deleteDirectory($staging);
        }
    }

    /** A restore into the site root never leaves the /recover-owner proof file behind: that name grants a password reset. */
    private function dropRecoveryProof(string $destination): void
    {
        if (rtrim($destination, '/\\') === rtrim(path(''), '/\\')) {
            @unlink(OwnerRecovery::path());
        }
    }

    protected function move(string $from, string $to): bool
    {
        return @rename($from, $to);
    }

    /** @return FileUploader */
    protected function uploader(): object
    {
        return app(FileUploader::class);
    }

    protected function restoreZipOptions(): array
    {
        return [
            'max_entries' => self::RESTORE_ZIP_MAX_ENTRIES,
            'max_total_size' => self::RESTORE_ZIP_MAX_TOTAL_SIZE,
            'min_compression_ratio' => 0.001,
            // A backup of app/ or a module IS PHP source: the extension filter cannot
            // apply here. Path containment stays enforced by safeExtractZip.
            'reject_dangerous_extensions' => false,
            // The engine never loads a dump into the database: the owner imports it, and it must not land in the root.
            'skip_entries' => [self::DATABASE_ENTRY],
        ];
    }

    protected function getRestoreDestination(string $type, string $dirName): ?string
    {
        $name = $this->filenames->extractNameFromDirBackup($dirName);

        $this->filenames->assertSafeBackupName($name);

        return match ($type) {
            'modules' => path('app/Modules/' . $name),
            'themes' => path('app/Themes/' . $name),
            'cms' => path(''),
            'vendor' => path('vendor'),
            'composer' => path(''),
            // The updater keeps its own engine copies in the root as cms-<date>.
            default => str_starts_with($type, 'cms-') ? path('') : null,
        };
    }
}
