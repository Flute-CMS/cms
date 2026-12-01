<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Translations\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

final class ToggleCommunitySyncAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $on = !(bool) config('lang.community_sync', true);
        config()->set('lang.community_sync', $on);
        config()->saveOne('lang');

        return ActionResult::make()
            ->toast(__($on ? 'admin-translations.community.on' : 'admin-translations.community.off'), 'success')
            ->reload('translations-community');
    }
}
