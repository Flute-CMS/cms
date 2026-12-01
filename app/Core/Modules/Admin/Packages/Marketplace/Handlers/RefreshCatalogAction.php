<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Marketplace\Handlers;

use Flute\Admin\Packages\Marketplace\Services\MarketplaceService;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Platform\Services\PlatformSyncService;
use Throwable;

/**
 * Drops the cached catalogue so the next storefront load fetches it fresh, and reads what the site owns.
 */
final class RefreshCatalogAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        try {
            app(MarketplaceService::class)->clearCache();
            // What was bought in the cabinet a moment ago belongs to the same list.
            app(PlatformSyncService::class)->syncAsked();
        } catch (Throwable $e) {
            logs()->warning('Marketplace cache clear failed: ' . $e->getMessage());

            return ActionResult::make()->toast(__('admin-marketplace.api_error'), 'error');
        }

        return ActionResult::make()
            ->toast(__('admin-marketplace.messages.refresh_success'), 'success')
            // The offline screen has no table to reload, and the rail counts change with the catalogue.
            ->location((string) url('/admin/marketplace'));
    }
}
