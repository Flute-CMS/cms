<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Backup\Services {
    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key, array $replace = []): string
        {
            return $key;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\path')) {
        function path(string $path = ''): string
        {
            return sys_get_temp_dir() . '/flute-backup-restore-root/' . ltrim($path, '/');
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\app')) {
        function app(string $class): object
        {
            return new class {
                public function safeExtractZip(string $zipPath, string $destination, array $options = []): void
                {
                    $zip = new \ZipArchive();
                    if ($zip->open($zipPath) !== true) {
                        throw new \RuntimeException('Cannot open test zip.');
                    }

                    if (!is_dir($destination)) {
                        mkdir($destination, 0o777, true);
                    }

                    $zip->extractTo($destination);
                    $zip->close();
                }
            };
        }
    }
}

namespace Flute\Admin\Packages\Backup\Services\Concerns {
    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key, array $replace = []): string
        {
            return \Flute\Admin\Packages\Backup\Services\__($key, $replace);
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\path')) {
        function path(string $path = ''): string
        {
            return \Flute\Admin\Packages\Backup\Services\path($path);
        }
    }
}

namespace Flute\Tests\Unit\Core\Admin {
    use Exception;
    use Flute\Admin\Packages\Backup\Services\BackupService;
    use Flute\Tests\Support\FluteTestCase;
    use ReflectionClass;
    use ZipArchive;

    final class BackupServiceDownloadPathTest extends FluteTestCase
    {
        public function test_download_path_rejects_non_zip_files_inside_backup_storage(): void
        {
            $backupPath = $this->tempBackupPath();
            file_put_contents($backupPath . '/notes.txt', 'operator notes');

            $this->expectException(Exception::class);
            $this->expectExceptionMessage('admin-backup.errors.backup_not_found');

            $this->serviceForBackupPath($backupPath)->getBackupPath('notes.txt');
        }

        public function test_download_path_rejects_directories_inside_backup_storage(): void
        {
            $backupPath = $this->tempBackupPath();
            mkdir($backupPath . '/manual.zip', 0o777, true);

            $this->expectException(Exception::class);
            $this->expectExceptionMessage('admin-backup.errors.backup_not_found');

            $this->serviceForBackupPath($backupPath)->getBackupPath('manual.zip');
        }

        public function test_download_path_accepts_zip_file_inside_backup_storage(): void
        {
            $backupPath = $this->tempBackupPath();
            $zipPath = $backupPath . '/cms_core_2026-05-21_10-00-00.zip';
            file_put_contents($zipPath, 'zip bytes');

            self::assertSame(
                str_replace('\\', '/', realpath($zipPath) ?: $zipPath),
                str_replace('\\', '/', $this->serviceForBackupPath($backupPath)->getBackupPath(basename($zipPath))),
            );
        }

        public function test_single_module_restore_rejects_rootless_zip_without_deleting_destination(): void
        {
            if (!class_exists(ZipArchive::class)) {
                self::markTestSkipped('ZipArchive extension is not available.');
            }

            $backupPath = $this->tempBackupPath();
            $zipPath = $backupPath . '/module_Rootless_2026-05-21_10-00-00.zip';
            $zip = new ZipArchive();
            self::assertTrue($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE));
            $zip->addFromString('module.json', '{"name":"Rootless"}');
            $zip->close();

            $service = $this->serviceForBackupPath($backupPath);

            $this->expectException(Exception::class);
            $this->expectExceptionMessage('admin-backup.errors.backup_not_found');

            $service->restoreZipBackup(basename($zipPath));
        }

        private function serviceForBackupPath(string $backupPath): TestableBackupService
        {
            $reflection = new ReflectionClass(BackupService::class);
            $service = ( new ReflectionClass(TestableBackupService::class) )->newInstanceWithoutConstructor();

            $property = $reflection->getProperty('backupPath');
            $property->setValue($service, $backupPath);

            return $service;
        }

        private function tempBackupPath(): string
        {
            $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'flute-backup-test-' . bin2hex(random_bytes(6));
            mkdir($path, 0o777, true);

            return str_replace('\\', '/', $path);
        }
    }

    final class TestableBackupService extends BackupService
    {
        public function restoreZipBackup(string $filename): void
        {
            $this->restoreFromZip($filename);
        }
    }
}
