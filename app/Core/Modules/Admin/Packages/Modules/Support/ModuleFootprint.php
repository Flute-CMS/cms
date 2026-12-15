<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Support;

use Flute\Core\App;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Update\Updaters\ModuleCompatibilityChecker;
use Throwable;

/**
 * What an installed module brings and needs, from module.json and the live route table, identified by its provider namespace.
 */
final class ModuleFootprint
{
    /**
     * Routes whose controller lives in the module's namespace, split into site
     * pages (GET, no placeholders first) and the rest.
     *
     * @return array{pages: list<string>, other: int}
     */
    public static function routes(ModuleInformation $module): array
    {
        $namespace = self::namespaceOf($module);
        if ($namespace === '') {
            return ['pages' => [], 'other' => 0];
        }

        $pages = [];
        $other = 0;

        try {
            foreach (router()->getRoutes()->all() as $route) {
                $controller = $route->getDefault('_controller');
                $class = is_array($controller) ? $controller[0] ?? '' : $controller;
                if (!is_string($class) || !str_starts_with(ltrim($class, '\\'), $namespace)) {
                    continue;
                }

                $path = $route->getPath();
                $isPage =
                    !str_starts_with($path, '/admin')
                    && !str_starts_with($path, '/api')
                    && ( $route->getMethods() === [] || in_array('GET', $route->getMethods(), true) );
                $isPage ? ( $pages[] = $path ) : $other++;
            }
        } catch (Throwable) {
            return ['pages' => [], 'other' => 0];
        }

        $pages = array_values(array_unique($pages));
        usort(
            $pages,
            static fn(string $a, string $b): int => [str_contains($a, '{'), $a] <=> [str_contains($b, '{'), $b],
        );

        return ['pages' => $pages, 'other' => $other];
    }

    /** "^2.0" or ">=2.0" reads as "2.0 and newer"; any other constraint stays as written. */
    private static function constraint(string $constraint): string
    {
        return (
            preg_match('/^(?:\^|>=|~)\s*(\d+(?:\.\d+)*)$/', trim($constraint), $m) === 1
                ? (string) __('admin-modules.view.or_newer', ['version' => $m[1]])
                : $constraint
        );
    }

    /**
     * Each requirement of module.json with whether this site meets it.
     *
     * @return list<array{label: string, ok: bool, present?: bool, href?: string}>
     */
    public static function requirements(ModuleInformation $module, ModuleManager $manager): array
    {
        $deps = self::toArray($module->dependencies);
        $versions = new ModuleCompatibilityChecker();
        $rows = [];

        if (is_string($deps['php'] ?? null)) {
            $rows[] = [
                'label' => 'PHP ' . self::constraint($deps['php']),
                'ok' => $versions->satisfiesVersionConstraint(PHP_VERSION, $deps['php']),
            ];
        }

        if (is_string($deps['flute'] ?? null)) {
            $rows[] = [
                'label' => 'Flute ' . self::constraint($deps['flute']),
                'ok' =>
                    $versions->satisfiesVersionConstraint(App::VERSION, $deps['flute'])
                        && !$versions->targetsFlute1($deps['flute']),
            ];
        }

        foreach (self::toArray($deps['extensions'] ?? []) as $key => $extension) {
            $name = is_string($key) ? $key : (string) $extension;
            $rows[] = ['label' => 'ext-' . $name, 'ok' => extension_loaded($name)];
        }

        foreach (self::toArray($deps['modules'] ?? []) as $key => $version) {
            $present = $manager->issetModule((string) $key);
            $ok = false;
            try {
                $ok = $present && $manager->getModule((string) $key)->status === ModuleManager::ACTIVE;
            } catch (Throwable) {
                $ok = false;
            }
            $rows[] = [
                // A module this site has is named as in the list; only an absent one keeps its key and version.
                'label' => $present
                    ? $manager->getModule((string) $key)->title()
                    : $key . ' ' . self::constraint((string) $version),
                'ok' => $ok,
                'present' => $present,
                'href' => (string) url('/admin/modules/' . rawurlencode((string) $key)),
            ];
        }

        foreach (self::toArray($deps['theme'] ?? []) as $key => $version) {
            $rows[] = [
                'label' => __('admin-modules.view.theme_requirement', ['theme' => $key, 'version' => $version]),
                'ok' => true,
            ];
        }

        return $rows;
    }

    /**
     * Installed modules that list this one among their module dependencies.
     *
     * @return array<string, string> key => title
     */
    public static function dependents(ModuleInformation $module, ModuleManager $manager): array
    {
        $names = [];
        foreach ($manager->getModules() as $other) {
            if (!$other instanceof ModuleInformation || $other->key === $module->key) {
                continue;
            }
            $modules = self::toArray(self::toArray($other->dependencies)['modules'] ?? []);
            if (array_key_exists($module->key, $modules) && $other->status !== ModuleManager::NOTINSTALLED) {
                $names[$other->key] = $other->title();
            }
        }

        return $names;
    }

    /** `Vendor\Pkg\Providers\XProvider` → `Vendor\Pkg\`. */
    public static function namespaceOf(ModuleInformation $module): string
    {
        $provider = ltrim((string) ( array_values($module->providers)[0] ?? '' ), '\\');
        $parts = explode('\\', $provider);

        return count($parts) > 2 ? implode('\\', array_slice($parts, 0, -2)) . '\\' : '';
    }

    /** @return array<array-key, mixed> */
    private static function toArray(mixed $value): array
    {
        return is_object($value) ? (array) $value : ( is_array($value) ? $value : [] );
    }
}
