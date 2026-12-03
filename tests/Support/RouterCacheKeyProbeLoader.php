<?php

declare(strict_types = 1);

namespace Flute\Tests\Support;

use Flute\Core\Router\AttributeRouteLoader;

/**
 * Exposes the cache key built for a directory scan, which must follow the controller set.
 */
final class RouterCacheKeyProbeLoader extends AttributeRouteLoader
{
    public function cacheKey(array $directories, string $namespace): string
    {
        return $this->buildDirectoriesCacheKey($directories, $namespace);
    }
}
