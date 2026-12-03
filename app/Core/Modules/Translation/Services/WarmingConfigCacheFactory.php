<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Translation\Services;

use Flute\Core\Optimize\CompiledPaths;
use Symfony\Component\Config\ConfigCacheFactoryInterface;
use Symfony\Component\Config\ConfigCacheInterface;

/**
 * Symfony loads a compiled catalogue through a private include of its own, which OPcache's update
 * protection refuses to cache while the file is young — the multi-megabyte parse then repeats on
 * every request until the window passes. The factory is the one seam that sees the catalogue's
 * exact path, so it warms the file right after the (re)build, also for one written by another
 * process moments ago.
 */
final class WarmingConfigCacheFactory implements ConfigCacheFactoryInterface
{
    public function __construct(
        private readonly ConfigCacheFactoryInterface $inner,
    ) {
    }

    public function cache(string $file, callable $callable): ConfigCacheInterface
    {
        $cache = $this->inner->cache($file, $callable);

        CompiledPaths::warmFresh($file);

        return $cache;
    }
}
