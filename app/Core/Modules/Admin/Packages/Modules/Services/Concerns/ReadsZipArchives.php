<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Services\Concerns;

use ZipArchive;

/**
 * Reading a package zip: its kind, its validity, and a safe extraction.
 */
trait ReadsZipArchives
{
    /**
     * Archive kind from entry names alone (nothing extracted): module or theme, at the root or one folder deep.
     * @param list<string> $entries zip entry names
     * @return 'module'|'theme'|null
     */
    public static function detectKind(array $entries): ?string
    {
        $found = [];
        foreach ($entries as $entry) {
            $entry = str_replace('\\', '/', $entry);
            if (str_starts_with($entry, '__MACOSX/')) {
                continue;
            }
            $parts = explode('/', $entry);
            if (count($parts) <= 2) {
                $found[end($parts)] = true;
            }
        }

        return isset($found['module.json']) ? 'module' : ( isset($found['theme.json']) ? 'theme' : null );
    }

    /** @return 'module'|'theme'|null null also for an unreadable archive */
    public static function detectZipKind(string $zipPath): ?string
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return null;
        }
        $entries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entries[] = (string) $zip->getNameIndex($i);
        }
        $zip->close();

        return self::detectKind($entries);
    }

    public function isValidZipArchive(string $filePath): bool
    {
        $zip = new ZipArchive();
        $result = $zip->open($filePath);

        if ($result === true) {
            $totalSize = 0;
            $maxSize = 100 * 1024 * 1024; // 100MB max extracted size

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stats = $zip->statIndex($i);
                if ($stats === false) {
                    $zip->close();

                    return false;
                }
                $totalSize += $stats['size'];

                if (
                    $stats['size'] > 0
                    && ( (int) $stats['comp_size'] <= 0 || ( $stats['comp_size'] / $stats['size'] ) < 0.001 )
                ) {
                    logs('security')->warning('Potential zip bomb detected with high compression ratio');
                    $zip->close();

                    return false;
                }

                if ($totalSize > $maxSize) {
                    logs('security')->warning('Potential zip bomb detected with large total size');
                    $zip->close();

                    return false;
                }
            }

            $zip->close();

            return true;
        }

        return false;
    }

    public function extractArchive(string $filePath, string $extractPath): bool
    {
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            return false;
        }

        $success = true;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = $zip->getNameIndex($i);
            if ($entryName === false) {
                $success = false;

                break;
            }

            // Normalize and reject path traversal patterns before any filesystem operations
            $normalizedEntry = str_replace('\\', '/', $entryName);
            if (
                str_contains($normalizedEntry, '../')
                || str_starts_with($normalizedEntry, '/')
                || str_starts_with($normalizedEntry, '..')
            ) {
                logs('security')->warning('Zip slip attempt detected (path traversal): ' . $entryName);
                $success = false;

                break;
            }

            $targetPath = $extractPath . '/' . $normalizedEntry;

            $dirToCreate = dirname($targetPath);
            if (!is_dir($dirToCreate)) {
                mkdir($dirToCreate, 0o755, true);
            }

            $realTarget = realpath(dirname($targetPath));
            $realExtract = realpath($extractPath);

            if (
                $realTarget === false
                || $realExtract === false
                || !$this->pathStaysInsideRoot($realTarget, $realExtract)
            ) {
                logs('security')->warning('Zip slip attempt detected: ' . $entryName);
                $success = false;

                break;
            }

            if (str_ends_with($entryName, '/')) {
                if (!is_dir($targetPath) && !mkdir($targetPath, 0o755, true) && !is_dir($targetPath)) {
                    $success = false;

                    break;
                }

                continue;
            }

            $stream = $zip->getStream($entryName);
            if (!$stream) {
                $success = false;

                break;
            }
            $out = fopen($targetPath, 'wb');
            if (!$out) {
                fclose($stream);
                $success = false;

                break;
            }
            stream_copy_to_stream($stream, $out);
            fclose($stream);
            fclose($out);
        }
        $zip->close();

        return $success;
    }
}
