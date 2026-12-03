<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager;

use Cycle\ORM\Exception\ORMException;
use DI\DependencyException;
use DI\NotFoundException;
use Flute\Core\Contracts\RequestBootableInterface;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Support\ModuleServiceProvider;
use Throwable;

class ModuleRegister
{
    use Concerns\GuardsProtectedBindings;

    protected const STATS_CACHE_KEY = 'modules.boot_times_stats';

    protected const STATS_MAX_SAMPLES = 100;

    /** Protected-binding guard outcomes. */
    public const ACTION_OK = 'ok';

    public const ACTION_WARN_ALLOWED = 'warn_allowed';

    public const ACTION_WARN_PROD = 'warn_prod';

    public const ACTION_THROW = 'throw';

    /** @var array<string, float> */
    protected static array $modulesBootTimes = [];

    /** @var list<RequestBootableInterface> Module providers that need a per-request bootRequest() pass. */
    protected static array $moduleRequestBootables = [];

    protected static bool $statsSaved = false;

    /** @var array<string, string> Modules whose register/boot threw: name => "Class: message". */
    protected static array $degradedModules = [];

    /**
     * @param array $providers List of service providers to register.
     * @throws DependencyException
     * @throws NotFoundException
     */
    public static function registerServiceProviders(array $providers): void
    {
        // Every module registers before any boots, so a boot can resolve a binding from a module later in the list.
        $registered = [];
        $carried = null;

        foreach ($providers as $provider) {
            try {
                if (empty($provider['active'])) {
                    continue;
                }

                $classPath = self::normalizeClassPath($provider['class']);

                if (!class_exists($classPath)) {
                    logs('modules')->error("Module {$classPath} wasn't found in the FileSystem!");

                    continue;
                }

                $class = self::instantiateClass($classPath);

                if (!$class instanceof ModuleServiceProvider) {
                    throw new \LogicException($classPath . ' must extend ' . ModuleServiceProvider::class);
                }

                $class->setModuleName($provider['module']);
                $class->setModuleVersion((string) ( $provider['version'] ?? '' ));

                $container = app()->getContainer();

                // The snapshot after one module is the one before the next: carried over, not read again.
                $bindingSnapshot = $carried ?? self::snapshotProtectedBindings($container);
                $carried = null;
                $before = self::protectedIdentity($container);

                $startRegisterTime = microtime(true);
                $class->register($container);
                self::$modulesBootTimes[$provider['module']] = microtime(true) - $startRegisterTime;

                $carried =
                    $before !== null && self::protectedIdentity($container) === $before
                        ? $bindingSnapshot
                        : self::enforceProtectedBindings(
                            $container,
                            $bindingSnapshot,
                            (string) ( $provider['module'] ?? '' ),
                        );

                $registered[] = [$provider, $class];
            } catch (Throwable $e) {
                $carried = null;
                self::failed($provider, $e);
            }
        }

        foreach ($registered as [$provider, $class]) {
            try {
                $container = app()->getContainer();
                $bindingSnapshot = $carried ?? self::snapshotProtectedBindings($container);
                $carried = null;
                $before = self::protectedIdentity($container);

                $startBootTime = microtime(true);
                $class->boot($container);
                $bootTime = microtime(true) - $startBootTime;

                if ($class instanceof RequestBootableInterface) {
                    self::$moduleRequestBootables[] = $class;
                }

                $carried =
                    $before !== null && self::protectedIdentity($container) === $before
                        ? $bindingSnapshot
                        : self::enforceProtectedBindings(
                            $container,
                            $bindingSnapshot,
                            (string) ( $provider['module'] ?? '' ),
                        );

                self::$modulesBootTimes[$provider['module']] = round(
                    self::$modulesBootTimes[$provider['module']] + $bootTime,
                    3,
                );

                if ($class->isExtensionsCallable() && !empty($class->extensions)) {
                    $extensionsStartTime = microtime(true);
                    // Extensions register outside the guard: what they bind must not be blamed on the next module.
                    $carried = null;

                    foreach ($class->extensions as $extension) {
                        $extension = self::instantiateClass($extension);
                        if (!method_exists($extension, 'register')) {
                            throw new \LogicException($extension::class . ' has no register() method');
                        }
                        $extension->register();
                    }

                    $extensionsTime = microtime(true) - $extensionsStartTime;

                    self::$modulesBootTimes[$provider['module']] += round($extensionsTime, 3);
                }
            } catch (Throwable $e) {
                $carried = null;
                self::failed($provider, $e);
            }
        }

        self::saveBootTimesStats();
    }

    /** @param array<string, mixed> $provider */
    private static function failed(array $provider, Throwable $e): void
    {
        self::markDegraded((string) ( $provider['module'] ?? $provider['class'] ?? '?' ), $e);

        // The licence ran out after this process decided to boot the module: it stays off, the site stays up.
        if (ModuleLicence::isLicenceError($e)) {
            logs('modules')->warning(
                'Module ' . ( $provider['module'] ?? '?' ) . ' refused to load: ' . $e->getMessage(),
            );

            return;
        }

        logs('modules')->error($e);

        if ($e instanceof ORMException && str_contains($e->getMessage(), 'Undefined schema')) {
            try {
                app(DatabaseConnection::class)->forceRefreshSchemaDeferred([$provider['module'] ?? null]);
            } catch (Throwable $refreshError) {
                logs('modules')->debug('Deferred schema refresh failed: ' . $refreshError->getMessage());
            }

            // The deferred refresh heals it on its own: aborting the boot would only repeat the error.
            return;
        }

        // A debug site shows the broken module at once; cron and queue workers (debug by definition) keep running.
        if (function_exists('is_debug') && is_debug() && !is_cli()) {
            throw $e;
        }
    }

    public static function markDegraded(string $module, Throwable $e): void
    {
        self::$degradedModules[$module] = $e::class . ': ' . $e->getMessage();
    }

    /** @return array<string, string> */
    public static function getDegradedModules(): array
    {
        return self::$degradedModules;
    }

    public static function getModulesBootTimes(): array
    {
        return self::$modulesBootTimes;
    }

    public static function getBootTimesStats(): array
    {
        try {
            if (!function_exists('cache')) {
                return [];
            }

            return cache()->get(self::STATS_CACHE_KEY, []);
        } catch (Throwable $e) {
            logs('modules')->debug('Failed to read module boot stats: ' . $e->getMessage());

            return [];
        }
    }

    public static function clearBootTimesStats(): void
    {
        try {
            if (function_exists('cache')) {
                cache()->delete(self::STATS_CACHE_KEY);
            }
        } catch (Throwable $e) {
            logs('modules')->debug('Failed to clear module boot stats: ' . $e->getMessage());
        }
    }

    protected static function saveBootTimesStats(): void
    {
        if (self::$statsSaved || empty(self::$modulesBootTimes)) {
            return;
        }

        self::$statsSaved = true;

        // A sample is a cache read and a write. Outside debug mode one request in twenty is plenty
        // for the averages the admin sees.
        if (function_exists('is_debug') && !is_debug() && random_int(1, 20) !== 1) {
            return;
        }

        $bootTimes = self::$modulesBootTimes;

        \Flute\Core\Cache\SWRQueue::queue('modules.boot_times', static function () use ($bootTimes): void {
            try {
                if (!function_exists('cache')) {
                    return;
                }

                $stats = cache()->get(self::STATS_CACHE_KEY, [
                    'samples' => [],
                    'modules' => [],
                    'last_updated' => null,
                ]);

                $timestamp = time();
                $stats['samples'][] = [
                    'time' => $timestamp,
                    'data' => $bootTimes,
                    'total' => array_sum($bootTimes),
                ];

                if (count($stats['samples']) > self::STATS_MAX_SAMPLES) {
                    $stats['samples'] = array_slice($stats['samples'], -self::STATS_MAX_SAMPLES);
                }

                foreach ($bootTimes as $module => $time) {
                    if (!isset($stats['modules'][$module])) {
                        $stats['modules'][$module] = [];
                    }
                    $stats['modules'][$module][] = $time;

                    if (count($stats['modules'][$module]) > self::STATS_MAX_SAMPLES) {
                        $stats['modules'][$module] = array_slice($stats['modules'][$module], -self::STATS_MAX_SAMPLES);
                    }
                }

                $stats['last_updated'] = $timestamp;

                cache()->set(self::STATS_CACHE_KEY, $stats, 86400 * 7);
            } catch (Throwable $e) {
                logs('modules')->debug('Failed to save module boot stats: ' . $e->getMessage());
            }
        });
    }

    /**
     * @param string $classPath Path to the class.
     * @return object New instance of the class.
     */
    protected static function instantiateClass(string $classPath): object
    {
        $path = self::normalizeClassPath($classPath);

        return new $path();
    }

    /**
     * @param string $class Original path to the class.
     * @return string Normalized path to the class.
     */
    protected static function normalizeClassPath(string $class): string
    {
        return str_replace('/', '\\', $class);
    }

    /**
     * Per-request bootRequest() for module providers: they never enter App::$providers, so App skips them.
     */
    public static function bootModuleRequestProviders(\DI\Container $container): void
    {
        foreach (self::$moduleRequestBootables as $provider) {
            try {
                $provider->bootRequest($container);
            } catch (Throwable $e) {
                logs('modules')->error($e);
            }
        }
    }
}
