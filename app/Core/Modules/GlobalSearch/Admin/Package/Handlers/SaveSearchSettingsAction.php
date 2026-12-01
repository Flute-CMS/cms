<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\GlobalSearch\Admin\Package\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\GlobalSearch\Admin\Package\Support\SearchSettingsWriter;

/**
 * Persists the module-wide switches. Provider flags have their own per-row action, so a stale form cannot disable a provider.
 */
final class SaveSearchSettingsAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $writer = new SearchSettingsWriter();

        $displayMode = (string) $ctx->input('display_mode', 'modal');

        $writer->save([
            'enabled' => filter_var($ctx->input('enabled', false), FILTER_VALIDATE_BOOLEAN),
            'only_authenticated' => filter_var($ctx->input('only_authenticated', false), FILTER_VALIDATE_BOOLEAN),
            'display_mode' => in_array($displayMode, ['modal', 'dropdown'], true) ? $displayMode : 'modal',
            'min_length' => max(0, min(64, (int) $ctx->input('min_length', 2))),
            'limit' => max(1, min(100, (int) $ctx->input('limit', 20))),
        ]);

        return ActionResult::make()->toast(__('search_module.admin.saved'), 'success');
    }
}
