<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager;

use Symfony\Component\Finder\Exception\DirectoryNotFoundException;
use Symfony\Component\Finder\Finder;

class ModuleFinder
{
    /**
     * @return array<string, string> module name => path to module.json
     */
    public static function getAllJson(string $modulesPath): array
    {
        $allModules = [];

        clearstatcache(true);

        if (!is_dir($modulesPath)) {
            return $allModules;
        }

        $items = @scandir($modulesPath);
        if ($items === false) {
            return $allModules;
        }

        foreach ($items as $item) {
            // Hidden names are never module keys: `.disabled`, and an update being swapped in.
            if (str_starts_with($item, '.')) {
                continue;
            }

            $moduleDir = rtrim($modulesPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $item;
            if (!is_dir($moduleDir)) {
                continue;
            }

            $jsonPath = $moduleDir . DIRECTORY_SEPARATOR . 'module.json';
            if (is_file($jsonPath)) {
                $real = realpath($jsonPath);
                $allModules[$item] = $real !== false ? $real : $jsonPath;

                continue;
            }

            // Archives may add a wrapper directory; depth 1 only, since a recursive scan per module is too slow.
            try {
                $found = (new Finder())
                    ->files()
                    ->name('module.json')
                    ->in($moduleDir)
                    ->depth('== 1')
                    ->getIterator();
                // A Finder iterator applies its filters on rewind(): valid() before it reports nothing.
                $found->rewind();

                if ($found->valid()) {
                    $allModules[$item] = $found->current()->getRealPath();
                }
            } catch (DirectoryNotFoundException) {
                continue;
            }
        }

        return $allModules;
    }

    public static function getModuleJson(string $jsonPath): string
    {
        if (!is_file($jsonPath)) {
            throw new \RuntimeException("module.json not found: {$jsonPath}");
        }

        $contents = file_get_contents($jsonPath);
        if ($contents === false) {
            throw new \RuntimeException("Unable to read module.json: {$jsonPath}");
        }

        return $contents;
    }
}
