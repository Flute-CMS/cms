<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Backup\Services;

use Exception;
use Flute\Core\Update\Updaters\ModuleDirectoryRemover;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ZipArchive;

/**
 * Filesystem and ZIP helpers for backups.
 */
class BackupArchiver
{
    public function createZipFromDirectory(string $sourcePath, string $zipPath): void
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new Exception(__('admin-backup.errors.cannot_create_zip'));
        }

        $realPath = realpath($sourcePath);
        if ($realPath === false) {
            $zip->close();

            throw new Exception(__('admin-backup.errors.cannot_create_zip'));
        }
        $this->addDirectoryToZip($zip, $realPath, basename($realPath));

        $zip->close();
        @chmod($zipPath, 0o600);
    }

    public function addDirectoryToZip(ZipArchive $zip, string $path, string $prefix): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($iterator as $file) {
            $relativePath = $prefix . '/' . str_replace('\\', '/', $iterator->getSubPathname());

            if (
                str_contains($relativePath, '/vendor/')
                || str_contains($relativePath, '/.git/')
                || str_ends_with($relativePath, '/.git')
                || str_contains($relativePath, '/node_modules/')
                || str_contains($relativePath, '/cache/')
            ) {
                continue;
            }

            if ($file->isDir()) {
                $zip->addEmptyDir($relativePath);
            } elseif ($file->isFile()) {
                $zip->addFile($file->getPathname(), $relativePath);
            }
        }
    }

    /**
     * A link is copied as a link, as the backup kept it. Nothing is written through a link already at the destination:
     * it is removed first, its target stays.
     */
    public function copyDirectory(string $source, string $destination): void
    {
        if (!is_dir($destination) && !@mkdir($destination, 0o755, true) && !is_dir($destination)) {
            throw new Exception('Cannot create ' . $destination);
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        );

        $failed = [];
        foreach ($iterator as $item) {
            $relative = $iterator->getSubPathname();
            $destPath = $destination . '/' . $relative;
            $link = $item->isLink() ? readlink($item->getPathname()) : null;

            if (is_link($destPath) || $link !== null && is_file($destPath)) {
                @unlink($destPath);
            } elseif ($link !== null && is_dir($destPath)) {
                $this->deleteDirectory($destPath);
            }

            $copied = match (true) {
                $link !== null => $link !== false && @symlink($link, $destPath),
                $item->isDir() => is_dir($destPath) || @mkdir($destPath, 0o755, true) || is_dir($destPath),
                default => @copy($item->getPathname(), $destPath),
            };
            if (!$copied) {
                $failed[] = $relative;
            }
        }

        if ($failed !== []) {
            throw new Exception('Cannot copy into ' . $destination . ': ' . implode(', ', array_slice($failed, 0, 20)));
        }
    }

    public function deleteDirectory(string $dir): bool
    {
        return ( new ModuleDirectoryRemover() )->remove($dir);
    }

    public function getDirectorySize(string $dir): int
    {
        $size = 0;

        if (!is_dir($dir)) {
            return $size;
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
            $dir,
            RecursiveDirectoryIterator::SKIP_DOTS,
        ));

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $size += $file->getSize();
            }
        }

        return $size;
    }

    public function formatBytes(int $bytes, int $precision = 2): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];

        $bytes = max($bytes, 0);
        $pow = min((int) floor(( $bytes ? log($bytes) : 0 ) / log(1024)), count($units) - 1);

        $bytes /= pow(1024, $pow);

        return round($bytes, $precision) . ' ' . $units[$pow];
    }
}
