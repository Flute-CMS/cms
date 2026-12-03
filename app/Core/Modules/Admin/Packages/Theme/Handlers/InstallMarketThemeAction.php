<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Theme\Handlers;

use Flute\Admin\Packages\Marketplace\Support\MarketplaceCatalog;
use Flute\Admin\Packages\Theme\Pages\ThemeListPage;
use Flute\Admin\Packages\Theme\Pages\ThemeMarketPage;
use Flute\Admin\Packages\Theme\Pages\ThemeViewPage;
use Flute\Admin\Packages\Theme\Support\ThemeAuditor;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Platform\Update\PlatformUpdaterService;
use Flute\Core\Theme\ThemeCacheKeys;
use RuntimeException;
use Throwable;

/**
 * Installs or updates a catalogue theme; never applies it, the operator applies it with its own confirmation.
 */
final class InstallMarketThemeAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $theme = ( new MarketplaceCatalog() )->findTheme((string) $ctx->input('id'));
        if ($theme === null) {
            return ActionResult::make()->toast(__('admin-theme.market.not_found'), 'error');
        }

        try {
            $key = (string) $theme['slug'];
            $result = app(PlatformUpdaterService::class)->install($key, 'theme');
            if (empty($result['ok'])) {
                throw new RuntimeException((string) ( $result['message'] ?? '' ));
            }
            ThemeCacheKeys::flushAll();
            ( new ThemeAuditor() )->record('admin.theme.installed_from_market', $key);
        } catch (Throwable $e) {
            return ActionResult::make()->toast(__('admin-theme.messages.install_error', [
                'message' => $e->getMessage(),
            ]), 'error');
        }

        return ActionResult::make()
            ->toastWithAction(
                __('admin-theme.messages.install_success', ['name' => $theme['name']]),
                __('admin-theme.index.details'),
                ThemeViewPage::url($key),
            )
            ->reload(ThemeListPage::BODY)
            ->reload(ThemeMarketPage::HEAD)
            ->reload(ThemeMarketPage::VIEW)
            ->reload(ThemeViewPage::HEAD)
            ->withDedicatedAudit();
    }
}
