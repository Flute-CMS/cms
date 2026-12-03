<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Admin\Packages\Marketplace\Support\MarketplaceCatalog;
use Flute\Admin\Packages\Marketplace\Support\ModuleLifecycle;
use Flute\Admin\Packages\Modules\Support\ModuleDeployAuditor;
use Flute\Admin\Packages\Modules\Support\ModuleResolver;
use Flute\Admin\Packages\Payment\Pages\GatewayAddPage;
use Flute\Admin\Packages\Payment\Support\GatewayAddDraft;
use Flute\Admin\Packages\Payment\Support\PaymentProviders;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\ModulesManager\ModuleActions;
use Flute\Core\ModulesManager\ModuleInstallRunner;
use Flute\Core\ModulesManager\ModuleManager;
use Throwable;

/**
 * Wizard step 'Provider': turns a payment module on without leaving the wizard. A module on disk is activated in place
 * (the Modules page's ModuleActions); a marketplace-only one is installed by the step's status poll, which moves on
 * once the module's driver is registered.
 */
final class EnablePaymentModuleAction
{
    /** The module asked for: `id` (row button) or the picked `provider` card (`module:<key>`). */
    /** A module on disk, else the marketplace record of that key (same resolver as Extensions). */
    public static function record(PageContext $ctx): ?object
    {
        $key = self::key($ctx);
        $module = ModuleResolver::resolve($key);
        if ($module !== null) {
            return $module;
        }

        return ( new ModuleLifecycle() )->resolveRecord(( new MarketplaceCatalog() )->keyForIdentity($key));
    }

    public static function key(PageContext $ctx): string
    {
        $id = trim((string) $ctx->input('id'));
        if ($id !== '') {
            return $id;
        }
        $provider = (string) $ctx->input('provider');

        return str_starts_with($provider, 'module:') ? trim(substr($provider, 7)) : '';
    }

    public function __invoke(PageContext $ctx): ActionResult
    {
        $key = self::key($ctx);
        $module = ModuleResolver::resolve($key);
        // Drivers before the install: the one that appears after it is the new provider.
        $known = PaymentProviders::driverKeys();

        if ($module === null) {
            // The card sends the catalogue slug ("c"); the archive installs under
            // the module key ("CardLink"). Keep both: download by slug, detect by key.
            $catalog = new MarketplaceCatalog();
            $row = $catalog->findBySlug($key) ?? $catalog->findByKey($key);
            if ($row === null) {
                return ActionResult::make()->toast(__('admin-modules.messages.module_not_found'), 'error');
            }
            $slug = (string) $row['slug'];

            ( new ModuleDeployAuditor() )->record('admin.marketplace.install_requested', $slug, ['activate' => true]);
            // Queued when a worker is alive, else run by the step's status poll
            // (ProviderPicker::status()) — the admin watches progress, never a silent reload.
            ModuleInstallRunner::request($slug);

            return $this->progress($slug, $known, ['module' => (string) $row['key'], 'job' => $slug]);
        }

        $manager = app(ModuleManager::class);
        $actions = app(ModuleActions::class);

        try {
            $audit = 'admin.module.activated';
            if ($module->status === ModuleManager::NOTINSTALLED) {
                // Install leaves the module disabled; the admin asked to turn it on.
                $actions->installModule($module, $manager);
                $manager->refreshModules();
                $module = $manager->getModule($module->key);
                $audit = 'admin.module.installed';
            }
            if ($module->status !== ModuleManager::ACTIVE) {
                $actions->activateModule($module, $manager);
            }
        } catch (Throwable $e) {
            logs('modules')->error('Payment module enable failed: ' . $e->getMessage(), [
                'module' => $module->key,
                'exception' => $e,
            ]);

            return ActionResult::make()->toastWithAction(
                __('admin-modules.messages.activation_error', ['message' => __('def.internal_server_error')]),
                __('def.details'),
                (string) url('/admin/logs'),
                'error',
            );
        }

        ( new ModuleDeployAuditor() )->record($audit, $module->key);

        return $this->progress($module->key, $known)->event('sidebar-refresh');
    }

    /**
     * @param list<string> $known
     * @param array{module?: string, job?: string} $extra
     */
    private function progress(string $key, array $known, array $extra = []): ActionResult
    {
        GatewayAddDraft::merge(['installing' => $key, 'known' => $known, 'module' => $key, 'job' => null, ...$extra]);

        return ActionResult::make()
            ->location(GatewayAddPage::stepUrl('provider') . '&installing=' . rawurlencode($key))
            ->withDedicatedAudit();
    }
}
