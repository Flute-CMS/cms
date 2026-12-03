<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Footer\Support;

use Flute\Core\Services\FooterService;
use Throwable;

/**
 * Drops the footer cache tag and the global layout key, so the public footer updates at once.
 * Failures are swallowed so a cache hiccup never breaks an admin action.
 */
trait BustsFooterCache
{
    protected function bustFooterCache(): void
    {
        try {
            cache()->deleteByTag(FooterService::CACHE_TAG);
            cache()->deleteImmediately('flute.global.layout');
        } catch (Throwable $e) {
            logs()->warning($e);
        }
    }
}
