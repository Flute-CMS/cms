<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Marketplace\Support;

use Flute\Admin\Packages\Marketplace\Services\MarketplaceService;
use Flute\Core\Database\Entities\Module;
use Flute\Core\ModulesManager\Exceptions\IonCubeUnavailableException;
use Flute\Core\ModulesManager\ModuleActions;
use Flute\Core\ModulesManager\ModuleDependencyInstaller;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Services\AuditLogService;
use Throwable;

/**
 * Shared lifecycle mutations (activate, deactivate, uninstall) for the page handlers and the detail surface.
 * Operates only on modules already present; no composer or network IO happens here.
 */
final class ModuleLifecycle
{
    private ModuleManager $modules;

    private ModuleActions $actions;

    private MarketplaceService $service;

    public function __construct(
        ?ModuleManager $modules = null,
        ?ModuleActions $actions = null,
        ?MarketplaceService $service = null,
    ) {
        $this->modules = $modules ?? app(ModuleManager::class);
        $this->actions = $actions ?? new ModuleActions();
        $this->service = $service ?? app(MarketplaceService::class);
    }

    public function resolveRecord(string $key): Module
    {
        try {
            $existing = Module::findOne(['key' => $key]);
            if ($existing !== null) {
                return $existing;
            }
        } catch (Throwable $e) {
            logs()->warning($e);
        }

        $module = new Module();
        $module->key = $key;

        return $module;
    }

    /**
     * @return array{ok: bool, message: string, help_url?: string}
     */
    public function activate(string $key): array
    {
        return $this->run(
            $key,
            'marketplace.module_activate',
            static function (
                ModuleActions $actions,
                ModuleManager $manager,
                $info,
            ): void {
                $info->assertRuntime();
                ( new ModuleDependencyInstaller($manager, $actions) )->ensure($info);
                $actions->activateModule($info, $manager);
            },
            'admin-marketplace.messages.module_activated',
        );
    }

    /**
     * @return array{ok: bool, message: string, help_url?: string}
     */
    public function deactivate(string $key): array
    {
        return $this->run(
            $key,
            'marketplace.module_deactivate',
            static function (
                ModuleActions $actions,
                ModuleManager $manager,
                $info,
            ): void {
                $actions->disableModule($info, $manager);
            },
            'admin-marketplace.messages.module_deactivated',
        );
    }

    /**
     * @return array{ok: bool, message: string, help_url?: string}
     */
    public function uninstall(string $key): array
    {
        return $this->run(
            $key,
            'marketplace.module_uninstall',
            static function (
                ModuleActions $actions,
                ModuleManager $manager,
                $info,
            ): void {
                $actions->uninstallModule($info, $manager);
            },
            'admin-marketplace.messages.module_uninstalled',
        );
    }

    /**
     * Shared lifecycle runner: guard, mutate, refresh, audit, clear caches.
     *
     * @param callable(ModuleActions, ModuleManager, mixed): void $mutate
     * @return array{ok: bool, message: string, help_url?: string}
     */
    private function run(string $key, string $auditAction, callable $mutate, string $successMessage): array
    {
        $key = trim($key);
        if ($key === '') {
            return ['ok' => false, 'message' => __('admin-marketplace.messages.module_not_found')];
        }

        try {
            if (!$this->modules->issetModule($key)) {
                return ['ok' => false, 'message' => __('admin-marketplace.messages.module_not_found')];
            }

            $info = $this->modules->getModule($key);
            $mutate($this->actions, $this->modules, $info);

            $this->modules->refreshModules();
            $this->audit($auditAction . '.success', $key, []);

            return ['ok' => true, 'message' => __($successMessage)];
        } catch (IonCubeUnavailableException $e) {
            return [
                'ok' => false,
                'message' => __($e->messageKey()),
                'help_url' => IonCubeUnavailableException::DOCS_URL,
            ];
        } catch (Throwable $e) {
            logs()->error($e);
            $this->audit($auditAction . '.failure', $key, ['error' => $e->getMessage()]);

            return ['ok' => false, 'message' => __('def.internal_server_error')];
        } finally {
            try {
                $this->service->clearCache();
            } catch (Throwable $e) {
                logs()->warning($e);
            }
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function audit(string $action, string $key, array $payload): void
    {
        try {
            app(AuditLogService::class)->record($action, 'marketplace.module', $key, $payload);
        } catch (Throwable $e) {
            logs()->warning($e);
        }
    }
}
