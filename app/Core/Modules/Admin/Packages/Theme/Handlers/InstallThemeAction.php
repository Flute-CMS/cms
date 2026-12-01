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
use Throwable;

/**
 * Install a not-installed filesystem theme; per-record authorization runs upstream (authorizeRecord).
 */
final class InstallThemeAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $key = (string) $ctx->input('id');
        if ($key === '') {
            return ActionResult::make()->toast(__('admin-theme.messages.not_found'), 'error');
        }

        try {
            app(ThemeActions::class)->installTheme($key);
            ThemeCacheKeys::flushAll();
            ( new ThemeAuditor() )->record('admin.theme.installed', $key);
        } catch (Throwable $e) {
            return ActionResult::make()->toast(__('admin-theme.messages.install_error', [
                'message' => $e->getMessage(),
            ]), 'error');
        }

        return ActionResult::make()
            ->toast(__('admin-theme.messages.install_success', ['name' => $key]), 'success')
            ->reload(ThemeListPage::BODY)
            ->reload(ThemeViewPage::HEAD)
            ->reload(ThemeViewPage::VIEW)
            ->withDedicatedAudit();
    }
}
