<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Marketplace\Handlers;

use Flute\Admin\Packages\Marketplace\Pages\MarketplaceModulePage;
use Flute\Admin\Packages\Marketplace\Support\MarketplaceCatalog;
use Flute\Admin\Packages\Marketplace\Support\ModuleLifecycle;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

/**
 * Uninstall an installed module.
 */
final class UninstallModuleAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $identity = (string) ( $ctx->input('key') ?: $ctx->input('id') );
        $key = ( new MarketplaceCatalog() )->keyForIdentity($identity);
        $result = ( new ModuleLifecycle() )->uninstall($key);

        if (!$result['ok']) {
            // Keep the failure on screen in a persistent block, not a corner toast.
            return ActionResult::make()->validationErrors(['_form' => $result['message']]);
        }

        return ActionResult::make()
            ->toast($result['message'], 'success')
            ->reload(MarketplaceModulePage::HEAD)
            ->reload(MarketplaceModulePage::VIEW)
            ->reload('marketplace-table')
            ->withDedicatedAudit();
    }
}
