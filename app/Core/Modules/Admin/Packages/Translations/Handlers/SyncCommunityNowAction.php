<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Translations\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Translation\Services\CommunityTranslationSync;

final class SyncCommunityNowAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $sync = app(CommunityTranslationSync::class);
        $result = $sync->run();

        if (( $result['reason'] ?? null ) === 'disabled') {
            return ActionResult::make()
                ->toast(__('admin-translations.community.off'), 'warning')
                ->reload('translations-community');
        }

        if (!( $result['ok'] ?? false )) {
            return ActionResult::make()
                ->toast(__('admin-translations.community.failed'), 'error')
                ->reload('translations-community');
        }

        return ActionResult::make()
            ->toast(__('admin-translations.community.synced', [':count' => $result['strings']]), 'success')
            ->reload('translations-community');
    }
}
