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
 * Per-record authorization runs upstream (authorizeRecord); this only activates and reloads the table fragment.
 */
final class ActivateThemeAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $key = (string) $ctx->input('id');
        if ($key === '') {
            return ActionResult::make()->toast(__('admin-theme.messages.not_found'), 'error');
        }

        try {
            app(ThemeActions::class)->activateTheme($key);
            ThemeCacheKeys::flushAll();
            ( new ThemeAuditor() )->record('admin.theme.activated', $key);
        } catch (Throwable $e) {
            return ActionResult::make()->toast(__('admin-theme.messages.enable_error', [
                'message' => $e->getMessage(),
            ]), 'error');
        }

        return ActionResult::make()
            ->toast(__('admin-theme.messages.enable_success', ['name' => $key]), 'success')
            ->reload(ThemeListPage::BODY)
            ->reload(ThemeViewPage::HEAD)
            ->reload(ThemeViewPage::VIEW)
            ->withDedicatedAudit();
    }
}
