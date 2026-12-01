<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Updaters;

/**
 * Recursively removes a directory tree, symlink-safe.
 */
class ModuleDirectoryRemover
{
    public function remove(string $directory): bool
    {
        if (is_link($directory)) {
            return unlink($directory);
        }

        if (!is_dir($directory)) {
            return false;
        }

        $items = scandir($directory) ?: [];

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $directory . '/' . $item;

            if (is_dir($path) && !is_link($path)) {
                $this->remove($path);
            } else {
                unlink($path);
            }
        }

        return rmdir($directory);
    }
}
