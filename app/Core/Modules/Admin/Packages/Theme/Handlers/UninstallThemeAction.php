<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Theme\Handlers;

use Flute\Admin\Packages\Theme\Pages\ThemeListPage;
use Flute\Admin\Packages\Theme\Pages\ThemeViewPage;
use Flute\Admin\Packages\Theme\Support\ThemeAuditor;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Theme\ThemeActions;
use Flute\Core\Theme\ThemeCacheKeys;
use Flute\Core\Theme\ThemeManager;
use Throwable;

/**
 * Uninstall a theme. The active standard theme can never be uninstalled; the per-record gate runs upstream.
 */
final class UninstallThemeAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $key = (string) $ctx->input('id');
        if ($key === '') {
            return ActionResult::make()->toast(__('admin-theme.messages.not_found'), 'error');
        }

        if ($key === ThemeManager::DEFAULT_THEME) {
            return ActionResult::make()->toast(__('admin-theme.messages.cant_delete_default'), 'error');
        }

        try {
            app(ThemeActions::class)->uninstallTheme($key);
            ThemeCacheKeys::flushAll();
            ( new ThemeAuditor() )->record('admin.theme.uninstalled', $key);
        } catch (Throwable $e) {
            return ActionResult::make()->toast(__('admin-theme.messages.delete_error', [
                'message' => $e->getMessage(),
            ]), 'error');
        }

        return ActionResult::make()
            ->toast(__('admin-theme.messages.delete_success', ['name' => $key]), 'success')
            ->reload(ThemeListPage::BODY)
            ->reload(ThemeViewPage::HEAD)
            ->reload(ThemeViewPage::VIEW)
            ->withDedicatedAudit();
    }
}
