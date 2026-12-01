<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Marketplace\Handlers;

use Flute\Admin\Packages\Marketplace\Pages\MarketplaceModulePage;
use Flute\Admin\Packages\Marketplace\Support\MarketplaceCatalog;
use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\ModulesManager\ModuleInstallRunner;

/**
 * Records an install or update with ModuleInstallRunner (queued only when a worker is alive); the card then polls for the result.
 * IDOR gate runs upstream in the descriptor's authorizeRecord guard.
 */
final class InstallModuleAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $identity = (string) ( $ctx->input('key') ?: $ctx->input('id') );
        $catalog = new MarketplaceCatalog();
        // Download by the catalogue slug ("c"), not the module's name ("CardLink").
        $row = $catalog->findBySlug($identity) ?? $catalog->findByKey($identity);

        if ($row === null) {
            return ActionResult::make()->validationErrors([
                '_form' => __('admin-marketplace.messages.module_not_found'),
            ]);
        }
        $slug = (string) $row['slug'];

        ModuleInstallRunner::request($slug);

        ( new AdminAuditRecorder() )->record('admin.marketplace.install_requested', 'module', $slug, [
            'slug' => $slug,
            'activate' => true,
        ]);

        return ActionResult::make()
            ->reload(MarketplaceModulePage::HEAD)
            ->reload(MarketplaceModulePage::VIEW)
            ->reload('marketplace-table')
            ->withDedicatedAudit();
    }
}
