<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Authorization\PermissionRegistry;
use Flute\Core\Authorization\PermissionSync;
use Flute\Core\Authorization\Policies\RolePolicy;
use Flute\Core\Authorization\Policies\UserPolicy;
use Flute\Core\Authorization\PolicyRegistry;
use Flute\Core\Cache\CacheKeys;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Seeders\CorePermissionsSeeder;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Optimize\CompiledPaths;
use Flute\Core\Services\UserService;
use Flute\Core\Support\AbstractServiceProvider;
use Psr\Container\ContainerInterface;
use Throwable;

class AuthorizationServiceProvider extends AbstractServiceProvider
{
    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            PolicyRegistry::class => \DI\create(PolicyRegistry::class)->constructor(\DI\get(ContainerInterface::class)),
            UserPolicy::class => \DI\create(UserPolicy::class)->constructor(\DI\get(UserService::class)),
            RolePolicy::class => \DI\create(RolePolicy::class)->constructor(\DI\get(UserService::class)),
            // Record-level gate for admin mutations: a registered policy wins, else the legacy string permission.
            AdminAuthorization::class => \DI\create(AdminAuthorization::class)
                ->constructor(\DI\get(UserService::class), \DI\get(PolicyRegistry::class)),
            // The core list is seeded here so the registry works before boot (console, tests); authz is unchanged.
            PermissionRegistry::class => \DI\factory(static function (): PermissionRegistry {
                $registry = new PermissionRegistry();
                ( new PermissionSync($registry) )->seedCore();

                return $registry;
            }),
            PermissionSync::class => \DI\create(PermissionSync::class)->constructor(\DI\get(PermissionRegistry::class)),
        ]);
    }

    public function boot(\DI\Container $container): void
    {
        $registry = $container->get(PolicyRegistry::class);
        $registry->register(User::class, UserPolicy::class);
        $registry->register(Role::class, RolePolicy::class);

        // Before install there are no modules to read and no tables to seed; the installer seeds them itself.
        if (!is_installed()) {
            return;
        }

        $this->syncModulePermissions($container);
        $this->persistCatalogOnDrift($container);
    }

    /**
     * Persists the permission catalog to the DB once a day per distinct catalog (keyed by a fingerprint of the names).
     * The mark is a file: with a failing cache a cache mark would run the seeder on every request.
     * Best-effort: a failure never breaks boot.
     */
    private function persistCatalogOnDrift(\DI\Container $container): void
    {
        try {
            $names = $container->get(PermissionRegistry::class)->names();
            sort($names);
            $fingerprint = md5(implode('|', $names));
            $stamp = storage_path('app/permission-catalog.' . CacheKeys::database());

            if ((int) @filemtime($stamp) > ( time() - 86400 ) && @file_get_contents($stamp) === $fingerprint) {
                return;
            }

            $container->get(CorePermissionsSeeder::class)->run();
            CompiledPaths::writeAtomic($stamp, $fingerprint);
        } catch (Throwable $e) {
            if (function_exists('logs')) {
                logs('modules')->warning('Permission catalog persist skipped: ' . $e->getMessage());
            }
        }
    }

    /**
     * Layers active-module permission declarations onto the registry, then
     * marks permissions from vanished modules as orphaned (kept, not deleted).
     *
     * Best-effort: a failure must never break boot; the core catalog is already seeded.
     */
    private function syncModulePermissions(\DI\Container $container): void
    {
        try {
            if (!$container->has(ModuleManager::class)) {
                return;
            }

            $registry = $container->get(PermissionRegistry::class);
            $sync = new PermissionSync($registry);

            $moduleManager = $container->get(ModuleManager::class);
            $activeModules = $moduleManager->getActive();

            $liveKeys = [];
            foreach ($activeModules as $module) {
                $sync->syncModule($module);
                $liveKeys[] = $module->key;
            }

            $sync->markOrphans($liveKeys);
        } catch (Throwable $e) {
            if (function_exists('logs')) {
                logs('modules')->warning('Module permission sync skipped: ' . $e->getMessage());
            }
        }
    }
}
