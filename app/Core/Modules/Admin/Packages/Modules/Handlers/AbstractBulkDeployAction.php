<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Handlers;

use Flute\Admin\Packages\Modules\Support\ModuleDeployAuditor;
use Flute\Admin\Packages\Modules\Support\ModuleResolver;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\ModulesManager\Exceptions\ModuleDependencyException;
use Flute\Core\ModulesManager\Exceptions\ModuleNeedsAdaptationException;
use Flute\Core\ModulesManager\ModuleActions;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;
use Throwable;

/**
 * Bulk activate, disable or uninstall. Non-aborting: each key is authorized per record, so one failure skips only that module.
 */
abstract class AbstractBulkDeployAction
{
    abstract protected function ability(): string;

    abstract protected function verb(ModuleActions $actions, ModuleInformation $module, ModuleManager $manager): void;

    abstract protected function auditAction(): string;

    protected function dependentsFirst(): bool
    {
        return false;
    }

    public function __invoke(PageContext $ctx): ActionResult
    {
        $ids = $ctx->input('selected', []);
        if (!is_array($ids) || $ids === []) {
            return ActionResult::make()->toast(__('admin-modules.messages.nothing_selected'), 'info');
        }

        $manager = app(ModuleManager::class);
        $actions = app(ModuleActions::class);
        $auth = app(AdminAuthorization::class);

        $done = 0;
        $skipped = 0;
        $needAdaptation = [];

        $modules = [];
        foreach ($ids as $raw) {
            $module = ModuleResolver::resolve((string) $raw);
            if ($module === null) {
                $skipped++;
                continue;
            }
            $modules[] = $module;
        }

        // The selection order never matters: switching on goes dependencies first, switching off or removing goes
        // dependents first, since a module another selected one requires is held back while that one is on.
        try {
            $modules = $manager->topologicallySortModules($modules);
        } catch (ModuleDependencyException) {
            // @mago-expect lint:no-empty-catch-clause — a dependency cycle (thrown in debug only): selection order stands.
        }
        if ($this->dependentsFirst()) {
            $modules = array_reverse($modules);
        }

        foreach ($modules as $module) {
            try {
                $auth->authorizeRecord($module, $this->ability(), 'admin.boss');
            } catch (Throwable) {
                $skipped++;
                continue;
            }

            try {
                $this->verb($actions, $module, $manager);
                ( new ModuleDeployAuditor() )->record($this->auditAction(), $module->key);
                $done++;
            } catch (ModuleNeedsAdaptationException) {
                $needAdaptation[] = $module->title();
                $skipped++;
            } catch (Throwable $e) {
                logs('modules')->warning('Bulk module operation failed: ' . $e->getMessage(), [
                    'module' => $module->key,
                ]);
                $skipped++;
            }
        }

        $message = __('admin-modules.messages.bulk_done', ['done' => $done, 'skipped' => $skipped]);
        if ($message === 'admin-modules.messages.bulk_done') {
            $message = sprintf('%s: %d (skipped %d)', __('admin-modules.messages.list_updated'), $done, $skipped);
        }

        $result = $needAdaptation === []
            ? ActionResult::make()->toast($message, $done > 0 ? 'success' : 'info')
            : ActionResult::make()->toastWithAction(
                $message . ' ' . __('admin-modules.legacy.bulk_skipped', ['names' => implode(', ', $needAdaptation)]),
                __('admin-modules.legacy.how_to'),
                ModuleNeedsAdaptationException::docsUrl(),
                'warning',
            );

        return $result->event('sidebar-refresh')->reload('modules-table')->withDedicatedAudit();
    }
}
