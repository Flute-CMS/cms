<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Update\Handlers;

use Flute\Admin\Packages\Marketplace\Support\MarketplaceCatalog;
use Flute\Admin\Packages\Update\Pages\UpdateCenterPage;
use Flute\Admin\Packages\Update\Queries\UpdateListQuery;
use Flute\Admin\Packages\Update\Support\CoreUpdate;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

/**
 * Forces a fresh update check for the active channel: clears the cache and re-fetches.
 */
final class CheckUpdatesAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        cache()->delete(UpdateListQuery::PLATFORM_CHECK);
        (new CoreUpdate())
            ->feed()
            ->refresh((string) config('app.update_channel', 'stable'), maxAge: 0);
        ( new MarketplaceCatalog() )->themes(true);

        return ActionResult::make()
            ->toast(__('admin-update.check_complete'), 'success')
            ->reload(UpdateCenterPage::PANEL);
    }
}
