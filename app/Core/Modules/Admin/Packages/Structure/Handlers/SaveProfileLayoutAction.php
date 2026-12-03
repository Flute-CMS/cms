<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Structure\Handlers;

use Flute\Admin\Packages\Structure\Pages\ProfileLayoutPage;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Profile\Support\ProfileOverviewLayout;
use Flute\Core\Services\AuditLogService;

/**
 * Posted: `columns` and `layout`, a JSON list of `{id, span, hidden}` in display order.
 * Stored entries of cards the form did not list (a module switched off) are kept.
 */
final class SaveProfileLayoutAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $cards = json_decode((string) $ctx->input('layout', ''), true);
        $posted = ProfileOverviewLayout::parse(['columns' => $ctx->input('columns'), 'cards' => $cards]);

        if (!is_array($cards) || count($posted->cards) !== count($cards)) {
            return ActionResult::make()->toast(__('admin-structure.messages.invalid'), 'error');
        }

        $layout = $posted->keeping(ProfileOverviewLayout::parse(config('profile.overview')));

        config()->set('profile.overview', $layout->toArray());
        config()->saveOne('profile');
        app(AuditLogService::class)->record('settings.profile_overview', 'settings', 'profile.overview', [
            'columns' => $layout->columns,
            'cards' => count($layout->cards),
            'hidden' => count(array_filter(array_column($layout->cards, 'hidden'))),
        ]);

        return ActionResult::make()
            ->toast(__('admin-structure.profile.saved'), 'success')
            ->markClean(ProfileLayoutPage::FORM)
            ->reload(ProfileLayoutPage::FORM)
            ->withDedicatedAudit();
    }
}
