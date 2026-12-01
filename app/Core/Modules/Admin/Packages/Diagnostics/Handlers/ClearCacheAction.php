<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Diagnostics\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Cache\CacheClearer;
use Symfony\Component\Filesystem\Exception\IOException;

final class ClearCacheAction
{
    private const LANG = 'admin-diagnostics.environment.cache.';

    public function __construct(
        private readonly CacheClearer $clearer,
    ) {
    }

    public function __invoke(PageContext $ctx): ActionResult
    {
        $full = (bool) $ctx->input('full');

        // Worded before the wipe: the translation catalogues are among what it removes.
        $done = __(self::LANG . ( $full ? 'cleared_full' : 'cleared' ));
        $failed = __(self::LANG . 'failed');

        // Half a wipe is worse than none: a closed tab must not stop it midway.
        ignore_user_abort(true);

        try {
            $this->clearer->clear($full);
        } catch (IOException $e) {
            logs()->warning('diagnostics.cache_clear_failed: ' . $e->getMessage());

            return ActionResult::make()->toast($failed, 'error');
        }

        return ActionResult::make()->toast($done, 'success');
    }
}
