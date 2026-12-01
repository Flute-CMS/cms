<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Theme\Handlers;

use Flute\Admin\Packages\Marketplace\Services\MarketplaceService;
use Flute\Admin\Packages\Theme\Pages\ThemeListPage;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Theme\ThemeCacheKeys;
use Flute\Core\Theme\ThemeManager;
use Throwable;

/**
 * Re-scans themes on disk and the catalogue; reloads the page body so new themes appear.
 */
final class RefreshThemesAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        try {
            ThemeCacheKeys::flushAll();
            app(ThemeManager::class)->reInitThemes();
            app(MarketplaceService::class)->getThemes(true);
        } catch (Throwable $e) {
            return ActionResult::make()->toast($e->getMessage(), 'error');
        }

        return ActionResult::make()
            ->toast(__('admin-theme.messages.refresh_success'), 'success')
            ->reload(ThemeListPage::BODY);
    }
}
