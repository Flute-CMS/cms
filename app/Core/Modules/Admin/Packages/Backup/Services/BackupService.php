<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Backup\Services;

use Exception;
use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Storage\Backup\DatabaseDumper;
use Flute\Core\Storage\Backup\PdoDumper;
use Flute\Core\Support\LifecycleLock;
use Flute\Core\Update\MaintenanceWindow;
use RuntimeException;
use Throwable;
use ZipArchive;

class BackupService
{
    use Concerns\ManagesBackupFiles;

    protected string $backupPath;

    protected ModuleManager $moduleManager;

    private ?BackupArchiver $archiver = null;

    private ?BackupFilenameParser $filenames = null;

    private ?BackupRestorer $restorer = null;

    public function __construct()
    {
        $this->backupPath = storage_path('backup');
        $this->moduleManager = app(ModuleManager::class);

        if (!is_dir($this->backupPath)) {
            mkdir($this->backupPath, 0o755, true);
        }
    }

    /**
     * Lazy so that instances created without the constructor (tests) work.
     */
    protected function archiver(): BackupArchiver
    {
        return $this->archiver ??= new BackupArchiver();
    }

    protected function filenames(): BackupFilenameParser
    {
        return $this->filenames ??= new BackupFilenameParser();
    }

    protected function restorer(): BackupRestorer
    {
        return $this->restorer ??= new BackupRestorer($this->backupPath, $this->archiver(), $this->filenames());
    }

    public function getBackups(): array
    {
        $backups = [];

        $zipFiles = glob($this->backupPath . '/*.zip') ?: [];
        foreach ($zipFiles as $file) {
            $filename = basename($file);
            $parts = $this->filenames()->parseBackupFilename($filename);
            $size = filesize($file) ?: 0;

            $backups[] = [
                'filename' => $filename,
                'path' => $file,
                'type' => $parts['type'],
                'name' => $parts['name'],
                'date' => $parts['date'],
                'size' => $size,
                'size_formatted' => $this->archiver()->formatBytes($size),
                'is_directory' => false,
            ];
        }

        $subDirs = ['modules', 'themes', 'cms', 'vendor', 'composer'];
        foreach ($subDirs as $subDir) {
            $subPath = $this->backupPath . '/' . $subDir;
            if (!is_dir($subPath)) {
                continue;
            }

            $dirs = glob($subPath . '/*', GLOB_ONLYDIR) ?: [];
            foreach ($dirs as $dir) {
                $dirName = basename($dir);
                $size = $this->archiver()->getDirectorySize($dir);
                $backups[] = [
                    'filename' => $subDir . '/' . $dirName,
                    'path' => $dir,
                    'type' => $this->filenames()->mapSubDirToType($subDir),
                    'name' => $this->filenames()->extractNameFromDirBackup($dirName),
                    'date' => $this->filenames()->extractDateFromDirBackup($dirName, $dir),
                    'size' => $size,
                    'size_formatted' => $this->archiver()->formatBytes($size),
                    'is_directory' => true,
                ];
            }
        }

        // Copies the updater saves before an engine update.
        $cmsDirs = glob($this->backupPath . '/cms-*', GLOB_ONLYDIR) ?: [];
        foreach ($cmsDirs as $dir) {
            $dirName = basename($dir);
            $size = $this->archiver()->getDirectorySize($dir);
            $backups[] = [
                'filename' => $dirName,
                'path' => $dir,
                'type' => 'cms',
                'name' => 'core',
                'date' => $this->filenames()->extractDateFromDirBackup($dirName, $dir),
                'size' => $size,
                'size_formatted' => $this->archiver()->formatBytes($size),
                'is_directory' => true,
            ];
        }

        usort($backups, static fn($a, $b) => $b['date'] <=> $a['date']);

        return $backups;
    }

    public function backupModule(string $moduleKey): string
    {
        $this->filenames()->assertSafeBackupName($moduleKey);

        if (!$this->moduleManager->issetModule($moduleKey)) {
            throw new Exception(__('admin-backup.errors.module_not_found'));
        }

        $modulePath = path('app/Modules/' . $moduleKey);
        if (!is_dir($modulePath)) {
            throw new Exception(__('admin-backup.errors.module_path_not_found'));
        }

        $filename = $this->filenames()->generateBackupFilename('module', $moduleKey);
        $zipPath = $this->backupPath . '/' . $filename;

        $this->archiver()->createZipFromDirectory($modulePath, $zipPath);

        return $filename;
    }

    public function backupTheme(string $themeKey): string
    {
        $this->filenames()->assertSafeBackupName($themeKey);

        $themePath = path('app/Themes/' . $themeKey);
        if (!is_dir($themePath)) {
            throw new Exception(__('admin-backup.errors.theme_path_not_found'));
        }

        $filename = $this->filenames()->generateBackupFilename('theme', $themeKey);
        $zipPath = $this->backupPath . '/' . $filename;

        $this->archiver()->createZipFromDirectory($themePath, $zipPath);

        return $filename;
    }

    public function backupCms(): string
    {
        $filename = $this->filenames()->generateBackupFilename('cms', 'core');
        $zipPath = $this->backupPath . '/' . $filename;

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new Exception(__('admin-backup.errors.cannot_create_zip'));
        }

        $directories = [
            'app/Core' => path('app/Core'),
            'app/Helpers' => path('app/Helpers'),
            'config' => path('config'),
            'bootstrap' => path('bootstrap'),
            'i18n' => path('i18n'),
        ];

        foreach ($directories as $prefix => $dir) {
            if (is_dir($dir)) {
                $this->archiver()->addDirectoryToZip($zip, $dir, $prefix);
            }
        }

        $rootFiles = ['composer.json', 'composer.lock', 'flute'];
        foreach ($rootFiles as $file) {
            $filePath = path($file);
            if (file_exists($filePath)) {
                $zip->addFile($filePath, $file);
            }
        }

        $zip->close();
        @chmod($zipPath, 0o600);

        return $filename;
    }

    public function backupAllModules(): string
    {
        $filename = $this->filenames()->generateBackupFilename('modules', 'all');
        $zipPath = $this->backupPath . '/' . $filename;

        $modulesPath = path('app/Modules');
        if (!is_dir($modulesPath)) {
            throw new Exception(__('admin-backup.errors.modules_path_not_found'));
        }

        $this->archiver()->createZipFromDirectory($modulesPath, $zipPath);

        return $filename;
    }

    public function backupAllThemes(): string
    {
        $filename = $this->filenames()->generateBackupFilename('themes', 'all');
        $zipPath = $this->backupPath . '/' . $filename;

        $themesPath = path('app/Themes');
        if (!is_dir($themesPath)) {
            throw new Exception(__('admin-backup.errors.themes_path_not_found'));
        }

        $this->archiver()->createZipFromDirectory($themesPath, $zipPath);

        return $filename;
    }

    public function backupFull(): string
    {
        foreach (glob($this->backupPath . '/.dump-*.sql') ?: [] as $stale) {
            @unlink($stale);
        }

        $filename = $this->filenames()->generateBackupFilename('full', 'backup');
        $zipPath = $this->backupPath . '/' . $filename;
        $dumpPath = $this->backupPath . '/.dump-' . bin2hex(random_bytes(6)) . '.sql';

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new Exception(__('admin-backup.errors.cannot_create_zip'));
        }

        $closed = false;

        try {
            foreach ($this->fullBackupSources() as $entry => $source) {
                if (is_dir($source)) {
                    $this->archiver()->addDirectoryToZip($zip, $source, $entry);
                } elseif (is_file($source)) {
                    $zip->addFile($source, $entry);
                }
            }

            // The dump holds every account and key of the site: owner-only before its first byte.
            if (!touch($dumpPath) || !chmod($dumpPath, 0o600)) {
                throw new Exception(__('admin-backup.errors.cannot_create_zip'));
            }
            $this->dumpDatabase($dumpPath);
            $zip->addFile($dumpPath, BackupRestorer::DATABASE_ENTRY);

            // The dump is read when the archive closes, so it may only go after that.
            $closed = true;
            if (!$zip->close() || !chmod($zipPath, 0o600)) {
                throw new Exception(__('admin-backup.errors.cannot_create_zip'));
            }
        } catch (Throwable $e) {
            if (!$closed) {
                @$zip->close();
            }
            @unlink($zipPath);

            throw $e;
        } finally {
            if (is_file($dumpPath)) {
                unlink($dumpPath);
            }
        }

        return $filename;
    }

    /**
     * @return array<string, string> archive path => directory or file
     */
    protected function fullBackupSources(): array
    {
        return [
            'app/Core' => path('app/Core'),
            'app/Helpers' => path('app/Helpers'),
            'app/Modules' => path('app/Modules'),
            'app/Themes' => path('app/Themes'),
            'config' => path('config'),
            'bootstrap' => path('bootstrap'),
            'i18n' => path('i18n'),
            'public/assets' => path('public/assets'),
            'storage/app/private' => path('storage/app/private'),
            'composer.json' => path('composer.json'),
            'composer.lock' => path('composer.lock'),
            'flute' => path('flute'),
        ];
    }

    /** Without mysqldump or pg_dump on the server the dump is made through PDO, as the updater makes its own. */
    protected function dumpDatabase(string $target): void
    {
        $dumper = new DatabaseDumper();

        try {
            $dumper->dumpTo($target);
        } catch (RuntimeException) {
            ( new PdoDumper($dumper->pdo()) )->dumpConsistent($target);
        }
    }

    public function restoreBackup(string $filename, bool $isDirectory): void
    {
        $lock = $this->lifecycleLock();
        $lock->acquireOrFail('backup-restore');

        try {
            $this->maintenance()->during(fn() => $isDirectory
                ? $this->restoreFromDirectory($filename)
                : $this->restoreFromZip($filename));
        } finally {
            $lock->release();
        }

        if (function_exists('cache')) {
            cache()->clear();
        }

        $this->audit('admin.backup.restored', $filename, ['is_directory' => $isDirectory]);
    }

    protected function lifecycleLock(): LifecycleLock
    {
        return app(LifecycleLock::class);
    }

    protected function maintenance(): MaintenanceWindow
    {
        return new MaintenanceWindow();
    }

    protected function restoreFromDirectory(string $relativePath): void
    {
        $this->restorer()->restoreFromDirectory($relativePath);
    }

    protected function restoreFromZip(string $filename): void
    {
        $this->restorer()->restoreFromZip($filename);
    }

    /**
     * @param array<string,mixed> $payload
     */
    private function audit(string $action, string $filename, array $payload = []): void
    {
        ( new AdminAuditRecorder() )->record($action, 'backup', $filename, $payload);
    }
}
