<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Redirects\Support;

use Flute\Core\Kernel\PageCacheStore;
use Flute\Core\Listeners\RedirectsListener;
use Throwable;

/**
 * Drops the cached rule set and the stored page copies.
 */
trait ClearsRedirectCache
{
    protected function clearRedirectCache(): void
    {
        try {
            RedirectsListener::forgetRules();
            PageCacheStore::flush();
        } catch (Throwable $e) {
            logs()->warning($e);
        }
    }
}
