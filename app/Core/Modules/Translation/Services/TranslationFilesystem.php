<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Translation\Services;

/**
 * Pure filesystem helpers for translation discovery; holds no state.
 */
class TranslationFilesystem
{
    /**
     * Scan a single language directory for *.php translation files.
     *
     * @return array<int,array<string,mixed>>
     */
    public function scanTranslationDirFiles(string $directory): array
    {
        if (!is_dir($directory)) {
            return [];
        }

        $finder = finder();
        $finder->files()->in($directory)->name('*.php');

        $files = [];
        foreach ($finder as $file) {
            $files[] = [
                'path' => $file->getPathname(),
                'locale' => $file->getRelativePath(),
                'domain' => basename($file->getFilename(), '.php'),
                'mtime' => (int) ( @filemtime($file->getPathname()) ?: 0 ),
            ];
        }

        return $files;
    }

    public function globSafe(string $pattern, int $flags = 0): array
    {
        $pattern = str_replace('\\', '/', $pattern);

        $matches = glob($pattern, $flags);

        return $matches === false ? [] : $matches;
    }

    public function getDirectoryMtime(string $directory): int
    {
        $mtime = @filemtime($directory) ?: 0;

        foreach ($this->globSafe($directory . '/*', GLOB_ONLYDIR) as $subdir) {
            $subdirMtime = @filemtime($subdir) ?: 0;
            if ($subdirMtime > $mtime) {
                $mtime = $subdirMtime;
            }
        }

        return $mtime;
    }

    public function normalizeTranslationPath(string $file): ?string
    {
        $normalized = str_replace('\\', '/', $file);

        if (is_file($normalized)) {
            return realpath($normalized) ?: $normalized;
        }

        if (PHP_OS_FAMILY !== 'Windows' && preg_match('#^([A-Za-z]):/(.*)$#', $normalized, $matches)) {
            $wslPath = '/mnt/' . strtolower($matches[1]) . '/' . $matches[2];
            if (is_file($wslPath)) {
                return realpath($wslPath) ?: $wslPath;
            }
        }

        return null;
    }

    public function normalizeTranslationDirectory(string $directory): ?string
    {
        $normalized = rtrim(str_replace('\\', '/', $directory), '/');

        if (is_dir($normalized)) {
            return realpath($normalized) ?: $normalized;
        }

        if (PHP_OS_FAMILY !== 'Windows' && preg_match('#^([A-Za-z]):/(.*)$#', $normalized, $matches)) {
            $wslPath = '/mnt/' . strtolower($matches[1]) . '/' . $matches[2];
            if (is_dir($wslPath)) {
                return realpath($wslPath) ?: $wslPath;
            }
        }

        return null;
    }
}
