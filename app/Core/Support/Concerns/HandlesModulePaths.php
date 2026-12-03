<?php

declare(strict_types = 1);

namespace Flute\Core\Support\Concerns;

use Flute\Core\Cache\CacheKeys;
use SplFileInfo;

trait HandlesModulePaths
{
    protected function getModulePath(string $path = ''): string
    {
        return $this->modulePathCache[$path] ??=
            path("app/Modules/{$this->getModuleName()}") . ( $path ? '/' . $path : '' );
    }

    protected function kebabCase(string $string): string
    {
        $string = preg_replace('/Component$/', '', $string);

        return strtolower(preg_replace('/([a-z])([A-Z])/', '$1-$2', $string));
    }

    /**
     * @return SplFileInfo[]
     */
    protected function getFilesFromDirectory(string $directory, ?int $cacheDuration = null): array
    {
        $dirHash = md5($directory);

        if (isset($this->directoryCache[$dirHash])) {
            return $this->directoryCache[$dirHash];
        }

        $moduleName = $this->getModuleName();
        $cacheKey = "module.{$moduleName}.files." . $dirHash;
        $duration = $cacheDuration ?? $this->defaultCacheDuration;

        $filePaths = cache()->callback(
            $cacheKey,
            static function () use ($directory) {
                if (!is_dir($directory)) {
                    return [];
                }

                $paths = [];
                $finder = finder()->files()->in($directory);

                foreach ($finder as $file) {
                    $paths[] = $file->getPathname();
                }

                return $paths;
            },
            $duration,
            [CacheKeys::moduleTag($moduleName)],
        );

        $result = array_map(static fn($path) => new SplFileInfo($path), $filePaths);

        $this->directoryCache[$dirHash] = $result;

        return $result;
    }
}
