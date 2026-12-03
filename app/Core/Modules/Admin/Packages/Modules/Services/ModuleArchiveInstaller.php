<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Services;

use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\Update\Updaters\ModuleDirectoryRemover;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use Throwable;

/**
 * Filesystem and archive mechanics for module installation; no HTTP concerns.
 */
class ModuleArchiveInstaller
{
    use Concerns\ReadsZipArchives;

    private const BACKUPS_KEPT = 3;

    /** Date-shaped, so the backups of theme `a` never match those of theme `a-2`. */
    public const DATED_SUFFIX_GLOB = '-[0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9]-[0-9][0-9][0-9][0-9][0-9][0-9]*';

    public function validateModuleStructure(string $moduleDir, array $requiredFiles): bool
    {
        foreach ($requiredFiles as $requiredFile) {
            if (!file_exists($moduleDir . '/' . $requiredFile)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<string> $requiredFields
     * @return array<string, mixed>|false
     */
    public function validateModuleJson(string $moduleJsonPath, array $requiredFields): array|false
    {
        if (!file_exists($moduleJsonPath)) {
            return false;
        }

        $moduleInfo = json_decode(file_get_contents($moduleJsonPath) ?: '', true);

        if (!$moduleInfo || !is_array($moduleInfo)) {
            return false;
        }

        foreach ($requiredFields as $field) {
            if (
                !isset($moduleInfo[$field])
                || !is_scalar($moduleInfo[$field])
                || trim((string) $moduleInfo[$field]) === ''
            ) {
                return false;
            }
        }

        if (
            isset($moduleInfo['key'])
            && ( !is_scalar($moduleInfo['key']) || trim((string) $moduleInfo['key']) === '' )
        ) {
            return false;
        }

        // The effective key (key, or name when key is absent) is interpolated
        // into filesystem paths and PSR-4 class names downstream — reject
        // anything that is not a plain identifier before it gets there.
        $effectiveKey = trim((string) ( $moduleInfo['key'] ?? $moduleInfo['name'] ?? '' ));
        if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $effectiveKey)) {
            return false;
        }

        return $moduleInfo;
    }

    /**
     * Moves a replaced folder to `<$backupBase>-<date>` rather than deleting it: `.git` and files the package wrote
     * stay recoverable. Only the newest {@see self::BACKUPS_KEPT} per base are kept. Runs after a
     * successful swap, so a failed move only logs and leaves the hidden folder where it is.
     */
    public function keepReplaced(string $previous, string $backupBase): void
    {
        $backup = $backupBase . '-' . date('Y-m-d-His');
        if (file_exists($backup)) {
            $backup .= '-' . bin2hex(random_bytes(2));
        }

        try {
            $files = new Filesystem();
            $files->mkdir(dirname($backup));
            if (is_link($previous)) {
                $this->keepLinkedCopy($previous, $backup);
            } else {
                $files->rename($previous, $backup);
            }
        } catch (Throwable $e) {
            logs('modules')->warning('The replaced folder stays at ' . $previous . ': ' . $e->getMessage());

            return;
        }

        $folders = glob($backupBase . self::DATED_SUFFIX_GLOB, GLOB_ONLYDIR) ?: [];
        rsort($folders);
        foreach (array_slice($folders, self::BACKUPS_KEPT) as $old) {
            $this->recursiveDelete($old);
        }
    }

    /**
     * A linked package root is kept as a copy of what it points to: moved into the backups, a relative link would point
     * elsewhere, and a restore refuses one that leads outside them.
     */
    private function keepLinkedCopy(string $link, string $backup): void
    {
        try {
            $this->recursiveCopy($link, $backup);
        } catch (Throwable $e) {
            $this->recursiveDelete($backup);

            throw $e;
        }
        unlink($link);
    }

    public function prepareTemporaryDirectory(string $relativePath): string
    {
        $path = storage_path($relativePath);
        if (!file_exists($path)) {
            mkdir($path, 0o755, true);
        }

        return $path;
    }

    public function getFileMimeType(string $filePath): string
    {
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = $finfo === false ? false : finfo_file($finfo, $filePath);
            if ($mime !== false) {
                return $mime;
            }
        }

        if (function_exists('mime_content_type')) {
            $mime = mime_content_type($filePath);
            if ($mime !== false) {
                return $mime;
            }
        }

        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        if ($ext === 'zip') {
            return 'application/zip';
        }

        return 'application/octet-stream';
    }

    public function findModuleDirectory(string $extractPath): ?string
    {
        if (file_exists($extractPath . '/module.json')) {
            return $extractPath;
        }

        $directories = glob($extractPath . '/*', GLOB_ONLYDIR) ?: [];
        foreach ($directories as $dir) {
            if (file_exists($dir . '/module.json')) {
                return $dir;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $moduleInfo */
    public function createTempModuleInfo(array $moduleInfo): ModuleInformation
    {
        return new ModuleInformation(
            json_encode($moduleInfo, JSON_THROW_ON_ERROR),
            (string) ( $moduleInfo['key'] ?? $moduleInfo['name'] ),
        );
    }

    public function pathStaysInsideRoot(string $path, string $root): bool
    {
        return $path === $root || str_starts_with($path, $root . DIRECTORY_SEPARATOR);
    }

    public function cleanupTempFiles(string $extractPath, string $filePath): void
    {
        if (is_dir($extractPath)) {
            $this->recursiveDelete($extractPath);
        }

        if (file_exists($filePath)) {
            unlink($filePath);
        }
    }

    /**
     * Swaps `$target` for a copy of `$source`, staged beside it, and runs `$install`; when that throws, the old folder
     * (or nothing) is put back. On success the old folder, with the files the new version dropped, goes to
     * {@see keepReplaced()}.
     *
     * @template T
     * @param callable(): T $install
     * @return T
     */
    public function replaceDirectory(string $source, string $target, callable $install, string $backupBase): mixed
    {
        $staging = dirname($target) . '/.incoming-' . bin2hex(random_bytes(6));
        $previous = is_dir($target) ? $staging . '-previous' : null;

        try {
            $this->recursiveCopy($source, $staging);
            if ($previous !== null && !rename($target, $previous) || !rename($staging, $target)) {
                throw new RuntimeException('Cannot swap in ' . $target);
            }
            $result = $install();
        } catch (Throwable $e) {
            $this->recursiveDelete($staging);
            if ($previous === null || is_dir($previous)) {
                $this->recursiveDelete($target);
            }
            if ($previous !== null && is_dir($previous)) {
                rename($previous, $target);
            }

            throw $e;
        }
        if ($previous !== null) {
            $this->keepReplaced($previous, $backupBase);
        }

        return $result;
    }

    /**
     * Throws on the first directory or file that is not written in full, whatever the error handler: a staged copy
     * is swapped in only when it is complete.
     */
    public function recursiveCopy(string $src, string $dst): void
    {
        $dir = opendir($src);
        if ($dir === false) {
            throw new RuntimeException('Cannot read directory ' . $src);
        }

        try {
            if (!is_dir($dst) && !@mkdir($dst, 0o755, true) && !is_dir($dst)) {
                throw new RuntimeException('Cannot create directory ' . $dst);
            }

            while (( $file = readdir($dir) ) !== false) {
                if ($file === '.' || $file === '..') {
                    continue;
                }

                $srcFile = $src . '/' . $file;
                $dstFile = $dst . '/' . $file;

                // A link stays a link: followed, a loop (node_modules) would recurse without end.
                if (is_link($srcFile)) {
                    $link = readlink($srcFile);
                    if ($link === false || !@symlink($link, $dstFile)) {
                        throw new RuntimeException('Cannot copy link ' . $srcFile);
                    }

                    continue;
                }

                if (is_dir($srcFile)) {
                    $this->recursiveCopy($srcFile, $dstFile);

                    continue;
                }

                clearstatcache(true, $dstFile);
                if (!@copy($srcFile, $dstFile) || filesize($srcFile) !== @filesize($dstFile)) {
                    throw new RuntimeException('Cannot copy ' . $srcFile . ' to ' . $dstFile);
                }
            }
        } finally {
            closedir($dir);
        }
    }

    /** Never follows a symlink: a link is removed, its target stays. */
    public function recursiveDelete(string $dir): void
    {
        ( new ModuleDirectoryRemover() )->remove($dir);
    }
}
