<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Handlers;

use Flute\Admin\Packages\Modules\Pages\ModuleViewPage;
use Flute\Admin\Packages\Modules\Support\ModuleDeployAuditor;
use Flute\Admin\Packages\Modules\Support\ModuleResolver;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\ModulesManager\Exceptions\IonCubeUnavailableException;
use Flute\Core\ModulesManager\Exceptions\ModuleDependencyException;
use Flute\Core\ModulesManager\Exceptions\ModuleNeedsAdaptationException;
use Flute\Core\ModulesManager\ModuleActions;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;
use Throwable;

/**
 * Shared single-module deploy flow (install, activate, disable, update, uninstall).
 * Per-record IDOR gate runs upstream in the descriptor's authorizeRecord guard.
 */
abstract class AbstractDeployAction
{
    abstract protected function successKey(): string;

    abstract protected function errorKey(): string;

    abstract protected function verb(ModuleActions $actions, ModuleInformation $module, ModuleManager $manager): void;

    abstract protected function auditAction(): string;

    /** A verb that leaves the module running offers its settings page right in the toast. */
    protected function leavesModuleActive(): bool
    {
        return false;
    }

    public function __invoke(PageContext $ctx): ActionResult
    {
        $module = ModuleResolver::resolve((string) $ctx->input('id'));
        if ($module === null) {
            return ActionResult::make()->toast(__('admin-modules.messages.module_not_found'), 'error');
        }

        $manager = app(ModuleManager::class);

        try {
            $this->verb(app(ModuleActions::class), $module, $manager);
        } catch (IonCubeUnavailableException $e) {
            return self::refresh(ActionResult::make()->toastWithAction(
                __($e->messageKey()),
                __('admin-marketplace.ioncube.install_guide'),
                IonCubeUnavailableException::DOCS_URL,
                'error',
            ));
        } catch (ModuleNeedsAdaptationException) {
            return self::refresh(ActionResult::make()->toastWithAction(
                __('admin-modules.legacy.refused', ['name' => $module->title()]),
                __('admin-modules.legacy.how_to'),
                ModuleNeedsAdaptationException::docsUrl(),
                'error',
            ));
        } catch (Throwable $e) {
            logs('modules')->error('Module operation failed: ' . $e->getMessage(), [
                'module' => $module->key,
                'exception' => $e,
            ]);

            // A missing dependency is something the admin can act on, so its reason is shown as is.
            $message = __($this->errorKey(), [
                'message' => $e instanceof ModuleDependencyException
                    ? $e->getMessage()
                    : __('def.internal_server_error'),
            ]);

            // The reason is only in the log file, so the toast links straight to it. A step that went
            // through before the failure (installed, but not turned on) still shows on the page.
            return self::refresh(ActionResult::make()->toastWithAction(
                $message,
                __('def.details'),
                (string) url('/admin/logs'),
                'error',
            ));
        }

        ( new ModuleDeployAuditor() )->record($this->auditAction(), $module->key);

        $message = __($this->successKey(), ['name' => $module->title()]);
        $result = $this->leavesModuleActive() && $module->settings !== ''
            ? ActionResult::make()->toastWithAction(
                $message,
                __('admin-modules.actions.configure'),
                (string) url($module->settings),
            )
            : ActionResult::make()->toast($message, 'success');

        // The "nothing installed yet" banner sits outside the reloaded fragments.
        return self::refresh($result)
            ->replace('[data-flute-component="modules-none-installed"]', '')
            ->withDedicatedAudit();
    }

    private static function refresh(ActionResult $result): ActionResult
    {
        return $result
            ->event('sidebar-refresh')
            ->reload('modules-table')
            ->reload(ModuleViewPage::HEAD)
            ->reload(ModuleViewPage::VIEW);
    }
}
