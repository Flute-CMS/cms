<?php

declare(strict_types = 1);

namespace Flute\Admin;

use Closure;
use DI\Container;
use Flute\Admin\Contracts\AdminPackageInterface;
use InvalidArgumentException;
use Symfony\Component\EventDispatcher\EventDispatcher;
use WeakMap;

class AdminPackageFactory
{
    /**
     * @var AdminPackageInterface[]
     */
    protected array $packages = [];

    protected EventDispatcher $dispatcher;

    protected string $packagesPath;

    protected string $baseNamespace;

    /** @var list<array{title: string, group: ?string, items: list<array<string, mixed>>, is_module: bool}>|null */
    protected ?array $moduleMenuItemsCache = null;

    protected bool $packagesLoaded = false;

    protected bool $initialized = false;

    protected bool $packagesSorted = true;

    /** @var array<int, array> */
    private array $directoryPermissions = [];

    /** @var array<int, true> spl_object_id of every package already initialized. */
    protected array $initializedPackages = [];

    public function __construct(
        EventDispatcher $dispatcher,
        string $packagesPath = 'app/Core/Modules/Admin/Packages',
        string $baseNamespace = 'Flute\Admin\Packages',
    ) {
        $this->dispatcher = $dispatcher;
        $this->packagesPath = rtrim(BASE_PATH . DIRECTORY_SEPARATOR . $packagesPath, DIRECTORY_SEPARATOR);
        $this->baseNamespace = rtrim($baseNamespace, '\\');
    }

    public function clearMenuCache(): void
    {
        $this->moduleMenuItemsCache = null;
    }

    public function registerPackage(AdminPackageInterface $package): void
    {
        $this->packages[] = $package;
        $this->moduleMenuItemsCache = null;
        $this->packagesSorted = false;

        // Providers may register from bootRequest(), after initialize() swept the factory: a late package still gets both hooks.
        if ($this->initialized) {
            $this->initializePackage($package);
            $this->runPackageHook($package, $package->boot(...));
        }

        $event = new Events\PackageRegisteredEvent($package);
        $this->dispatcher->dispatch($event, Events\PackageRegisteredEvent::NAME);
    }

    public function initializePackages(): void
    {
        $this->sortPackages();

        // Only what this pass has not seen: a late package already ran both hooks, and running them twice doubles its routes.
        $pending = array_values(array_filter(
            $this->packages,
            fn(AdminPackageInterface $package): bool => !isset($this->initializedPackages[spl_object_id($package)]),
        ));

        foreach ($pending as $package) {
            $this->initializePackage($package);
        }

        foreach ($pending as $package) {
            $this->runPackageHook($package, $package->boot(...));
        }

        $this->initialized = true;
    }

    private function initializePackage(AdminPackageInterface $package): void
    {
        $this->initializedPackages[spl_object_id($package)] = true;
        $this->runPackageHook($package, $package->initialize(...));

        $this->dispatcher->dispatch(new Events\PackageInitializedEvent($package), Events\PackageInitializedEvent::NAME);
    }

    /** @param Closure(): void $hook */
    private function runPackageHook(AdminPackageInterface $package, Closure $hook): void
    {
        $permissions = $this->directoryPermissions[spl_object_id($package)] ?? [];
        if ($permissions !== [] && ( !is_cli() || defined('FLUTE_WORKER') && FLUTE_WORKER )) {
            router()->group(['middleware' => 'can:' . implode(',', $permissions)], $hook);

            return;
        }

        $hook();
    }

    /** Priority owns menu and route order — a late registration must not skip it. */
    private function sortPackages(): void
    {
        if ($this->packagesSorted) {
            return;
        }

        usort(
            $this->packages,
            static fn(AdminPackageInterface $a, AdminPackageInterface $b) => $a->getPriority() <=> $b->getPriority(),
        );
        $this->packagesSorted = true;
    }

    /**
     * @return AdminPackageInterface[]
     */
    public function getPackages(): array
    {
        $this->sortPackages();

        return $this->packages;
    }

    /** @var WeakMap<Container, array<string, AdminPackageInterface>>|null */
    private static ?WeakMap $bootPackages = null;

    private function package(string $className): AdminPackageInterface
    {
        $packages = self::$bootPackages ??= new WeakMap();
        $container = app()->getContainer();
        $packages[$container] ??= [];

        return $packages[$container][$className] ??= $container->get($className);
    }

    private function registerDirectoryPackage(AdminPackageInterface $package): void
    {
        $permissions = $package->getPermissions();
        if ($permissions !== [] || is_cli()) {
            $this->directoryPermissions[spl_object_id($package)] = $permissions;
            $this->registerPackage($package);
        }
    }

    public function loadPackagesFromDirectory(): void
    {
        if ($this->packagesLoaded) {
            return;
        }

        if (!is_dir($this->packagesPath)) {
            throw new InvalidArgumentException("Packages directory does not exist: {$this->packagesPath}");
        }

        $cacheKey = 'admin_packages_' . md5($this->packagesPath);
        $cachedPackages = cache()->get($cacheKey);

        if ($cachedPackages !== null && !is_debug()) {
            foreach ($cachedPackages as $className) {
                if (!class_exists($className)) {
                    continue;
                }

                $package = $this->package($className);

                $this->registerDirectoryPackage($package);
            }

            $this->packagesLoaded = true;

            return;
        }

        $finder = finder();
        $finder->files()->in($this->packagesPath)->depth('< 2')->name('*.php');

        $packageClasses = [];

        foreach ($finder as $file) {
            $relativePath = $file->getRelativePath();

            $className = $this->baseNamespace;
            if ($relativePath) {
                $className .= '\\' . str_replace(DIRECTORY_SEPARATOR, '\\', $relativePath);
            }

            $className .= '\\' . $file->getBasename('.php');

            if (!class_exists($className)) {
                continue;
            }

            if (!is_subclass_of($className, AdminPackageInterface::class)) {
                continue;
            }

            $packageClasses[] = $className;

            /** @var AdminPackageInterface $package */
            $package = $this->package($className);

            $this->registerDirectoryPackage($package);
        }

        if (!empty($packageClasses) && !is_debug()) {
            cache()->set($cacheKey, $packageClasses, 86400);
        }

        $this->packagesLoaded = true;
    }

    /**
     * Admin entries of module packages, filtered by permission. An item's `group` places it in a core shell group.
     *
     * @return list<array{title: string, group: ?string, items: list<array<string, mixed>>, is_module: bool}>
     */
    public function getModuleMenuItems(): array
    {
        if ($this->moduleMenuItemsCache !== null) {
            return $this->moduleMenuItemsCache;
        }

        $permissionsCache = [];
        $moduleItems = [];

        $this->sortPackages();

        foreach ($this->packages as $package) {
            $moduleName = $this->getModuleNameFromPackage($package);
            if ($moduleName === null) {
                continue;
            }

            $permissions = $this->directoryPermissions[spl_object_id($package)] ?? [];
            if ($permissions !== [] && !is_cli() && !user()->can($permissions)) {
                continue;
            }

            try {
                $packageMenuItems = $package->getMenuItems();
            } catch (\Throwable $e) {
                // One broken package (badge query, update check) must not 500
                logs()->error('Admin nav: menu items failed for ' . $package::class . ': ' . $e->getMessage());

                continue;
            }

            foreach ($packageMenuItems as $item) {
                if (!is_array($item) || ( $item['type'] ?? null ) === 'header') {
                    continue;
                }

                if (!$this->checkItemPermission($item, $permissionsCache)) {
                    continue;
                }

                $moduleItems[$moduleName][] = $item;
            }
        }

        $sections = [];
        foreach ($moduleItems as $moduleName => $items) {
            $sections[] = [
                'title' => $moduleName,
                'group' => $this->sectionGroup($items),
                'items' => $items,
                'is_module' => true,
            ];
        }

        $this->moduleMenuItemsCache = $sections;

        return $sections;
    }

    /**
     * Adopts a core shell group only when every item agrees on it; a mixed declaration stays in the module's section.
     *
     * @param list<array<string, mixed>> $items
     */
    protected function sectionGroup(array $items): ?string
    {
        $groups = [];

        foreach ($items as $item) {
            $group = $item['group'] ?? null;
            $groups[] = is_string($group) && $group !== '' ? $group : null;
        }

        $unique = array_values(array_unique($groups, SORT_REGULAR));

        return count($unique) === 1 ? $unique[0] : null;
    }

    protected function getModuleNameFromPackage(AdminPackageInterface $package): ?string
    {
        $basePath = $package->getBasePath();

        if (str_contains($basePath, 'app' . DIRECTORY_SEPARATOR . 'Modules' . DIRECTORY_SEPARATOR)) {
            preg_match('/app[\/\\\\]Modules[\/\\\\]([^\/\\\\]+)/', $basePath, $matches);
            if (!empty($matches[1])) {
                return $matches[1];
            }
        }

        return null;
    }

    protected function checkItemPermission(array $item, array &$permissionsCache): bool
    {
        if (!isset($item['permission'])) {
            return true;
        }

        $permissions = $item['permission'];
        if (!is_string($permissions) && !is_array($permissions)) {
            return false;
        }
        $mode = isset($item['permission_mode']) ? strtolower($item['permission_mode']) : 'all';
        $cacheKey = $this->getPermissionCacheKey($permissions, $mode);

        if (!isset($permissionsCache[$cacheKey])) {
            $permissionsCache[$cacheKey] = $this->userHasPermissions($permissions, $mode);
        }

        return $permissionsCache[$cacheKey];
    }

    /** @param string|array<mixed> $permissions */
    protected function getPermissionCacheKey(string|array $permissions, string $mode): string
    {
        if (is_array($permissions)) {
            return $mode . '_' . implode('_', $permissions);
        }

        return 'single_' . $permissions;
    }

    /** @param string|array<mixed> $permissions */
    protected function userHasPermissions(string|array $permissions, string $mode = 'all'): bool
    {
        if (is_array($permissions)) {
            return $mode === 'any' ? user()->canAny($permissions) : user()->canAll($permissions);
        }

        return user()->can($permissions);
    }
}
