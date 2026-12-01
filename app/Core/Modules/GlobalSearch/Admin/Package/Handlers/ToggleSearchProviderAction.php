<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\GlobalSearch\Admin\Package\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\GlobalSearch\Admin\Package\Support\SearchSettingsWriter;
use Flute\Core\Modules\GlobalSearch\Services\SearchRegistry;

/**
 * Flip one search provider on or off.
 *
 * The row id is the provider key; it is only accepted when the registry knows
 * it, so an arbitrary key can never be written into the config file.
 */
final class ToggleSearchProviderAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $key = trim((string) $ctx->input('id', ''));

        $known = [];
        foreach (app(SearchRegistry::class)->all() as $provider) {
            $known[] = $provider->getKey();
        }

        if ($key === '' || !in_array($key, $known, true)) {
            return ActionResult::make()->toast(__('search_module.admin.provider_unknown'), 'error');
        }

        $enabled = !app(SearchRegistry::class)->isProviderEnabled($key);

        ( new SearchSettingsWriter() )->save(['providers' => [$key => $enabled]]);

        return ActionResult::make()
            ->toast(
                __($enabled ? 'search_module.admin.provider_enabled' : 'search_module.admin.provider_disabled'),
                'success',
            )
            ->reload('search-providers');
    }
}
