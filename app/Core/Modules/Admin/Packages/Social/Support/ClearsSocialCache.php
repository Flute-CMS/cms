<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Social\Support;

use Throwable;

/**
 * Shared cache-busting helper for the social action handlers.
 *
 * Clears the driver scan and public social and layout caches after a mutation; failures are swallowed on purpose.
 */
trait ClearsSocialCache
{
    protected function clearSocialCache(): void
    {
        try {
            cache()->deleteImmediately('available_social_drivers');
            cache()->deleteImmediately('flute.social_networks');
            cache()->deleteImmediately('flute.global.layout');
        } catch (Throwable $e) {
            logs()->warning($e);
        }
    }
}
