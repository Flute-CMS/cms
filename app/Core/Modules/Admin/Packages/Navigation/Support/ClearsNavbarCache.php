<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Navigation\Support;

use Flute\Core\Services\NavbarService;
use Throwable;

/**
 * Clears the tagged navbar cache and the global layout. Failures are swallowed so a cache hiccup never breaks an admin action.
 */
trait ClearsNavbarCache
{
    protected function clearNavbarCache(): void
    {
        try {
            cache()->deleteByTag(NavbarService::CACHE_TAG);
            cache()->deleteImmediately('flute.global.layout');
        } catch (Throwable $e) {
            logs()->warning($e);
        }
    }
}
