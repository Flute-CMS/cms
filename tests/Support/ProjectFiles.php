<?php

declare(strict_types = 1);

namespace Flute\Tests\Support;

use FilesystemIterator;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/** Recursive file listing for tests that scan the tree. */
final class ProjectFiles
{
    /**
     * Files under $dir whose name ends with $suffix. Dot folders (a module's .git holds more files than the
     * whole engine), node_modules and vendor are never entered; $skip prunes more folders by absolute path.
     *
     * @param list<string> $skip
     * @return list<string>
     */
    public static function under(string $dir, string $suffix = '.php', array $skip = []): array
    {
        if (!is_dir($dir)) {
            return [];
        }

        $skip = array_map(static fn(string $path): string => rtrim($path, '/\\'), $skip);
        $tree = new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            static function (SplFileInfo $entry) use ($skip): bool {
                if (!$entry->isDir()) {
                    return true;
                }

                $name = $entry->getFilename();

                return $name[0] !== '.'
                && $name !== 'node_modules'
                && $name !== 'vendor'
                && !in_array($entry->getPathname(), $skip, true);
            },
        );
        $files = [];

        // Other test workers add and remove fixture folders under the scanned roots: one gone mid-walk is skipped.
        $walk = new RecursiveIteratorIterator(
            $tree,
            RecursiveIteratorIterator::LEAVES_ONLY,
            RecursiveIteratorIterator::CATCH_GET_CHILD,
        );

        foreach ($walk as $file) {
            if (str_ends_with($file->getFilename(), $suffix)) {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }
}
