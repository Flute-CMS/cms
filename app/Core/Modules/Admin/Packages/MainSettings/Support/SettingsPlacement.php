<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Support;

use Flute\Admin\Packages\MainSettings\MainSettingsPackage;
use Flute\Admin\Packages\MainSettings\Pages\SettingsPage;
use Flute\Admin\Packages\Modules\Support\ModuleFootprint;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Admin\UI\Settings\SettingsSection;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Throwable;

/**
 * Where a settings section is edited: core sections and module sections placed in a core group stay on site settings; other module sections get their own page.
 */
final class SettingsPlacement
{
    /** Key of the active module whose namespace holds $class; '' for the core. */
    public static function ownerOf(object|string $class): string
    {
        $class = ltrim(is_object($class) ? $class::class : $class, '\\');

        try {
            foreach (app(ModuleManager::class)->getActive() as $module) {
                $namespace = ModuleFootprint::namespaceOf($module);
                if ($namespace !== '' && str_starts_with($class, $namespace)) {
                    return $module->key;
                }
            }
        } catch (Throwable) {
            return '';
        }

        return '';
    }

    public static function modulePath(string $key): string
    {
        return '/admin/modules/' . rawurlencode($key) . '/settings';
    }

    /** Full address of a section, `~input` focusing one of its fields. */
    public static function urlFor(SettingsSection $section, string $input = ''): string
    {
        $elsewhere = SettingsPage::ELSEWHERE[$section->id] ?? null;
        if ($elsewhere !== null) {
            return (string) url($elsewhere);
        }

        $base = $section->onModulePage() ? self::modulePath($section->owner) : '/admin/main-settings';

        return (string) url($base) . '#' . $section->id . ( $input !== '' ? '~' . $input : '' );
    }

    /**
     * Address of a section by id, wherever its owner placed it. The shell asks on every admin page, and answering
     * builds the whole settings registry, so the answer is cached until the set of active modules changes.
     */
    public static function urlOf(string $id): string
    {
        $resolve = static function () use ($id): string {
            $section = app(SettingsRegistry::class)->section($id);

            return $section !== null ? self::urlFor($section) : (string) url('/admin/main-settings') . '#' . $id;
        };

        try {
            $modules = app(ModuleManager::class)
                ->getActive()
                ->map(static fn(ModuleInformation $m): string => $m->key . '@' . $m->installedVersion)
                ->implode(',');
        } catch (Throwable) {
            return $resolve();
        }

        return (string) cache()->callback(
            'admin.settings.url.' . $id . '.' . md5($modules . '|' . url('/')),
            $resolve,
            86400,
        );
    }

    /** Address of a section whose page leads back to the admin screen at $from. */
    public static function urlOfFrom(string $id, string $from): string
    {
        [$base, $fragment] = array_pad(explode('#', self::urlOf($id), 2), 2, null);

        return (
            $base
            . ( str_contains($base, '?') ? '&' : '?' )
            . 'back='
            . rawurlencode($from)
            . ( $fragment !== null ? '#' . $fragment : '' )
        );
    }

    /**
     * Sections of a module's own settings page this user may edit.
     *
     * @return list<SettingsSection>
     */
    public static function moduleSections(SettingsRegistry $registry, string $key, PageContext $ctx): array
    {
        return array_values(array_filter(
            $registry->sections(),
            static fn(SettingsSection $s): bool => (
                $s->owner === $key
                && $s->onModulePage()
                && ( $registry->definitionsFor($s->id) !== [] || $s->actions !== [] )
                && SettingsPage::canEditSection($ctx, $s->id, $registry)
            ),
        ));
    }

    /**
     * A screen of a module that has its own settings gets a "Settings" button in its
     * page header, for whoever may edit them.
     */
    public static function headerLink(Page $page, Schema $schema, PageContext $ctx): void
    {
        if ($page instanceof SettingsPage) {
            return;
        }

        $owner = self::ownerOf($page);
        if ($owner === '' || !self::declaresSettings($owner)) {
            return;
        }

        foreach ($schema->components() as $component) {
            if ($component->getType() !== 'page-header') {
                continue;
            }
            if (self::moduleSections(self::registryOf($owner), $owner, $ctx) !== []) {
                $component->prependChild(Component::make('button', 'module-settings-link')->props([
                    'label' => 'admin-main-settings.module.open',
                    'icon' => 'sl.linear.settings',
                    'variant' => 'secondary',
                    'href' => (string) url(self::modulePath($owner)),
                ]));
            }

            return;
        }
    }

    /**
     * Only this module's sections: building the full registry is not needed for the settings button.
     */
    private static function registryOf(string $owner): SettingsRegistry
    {
        $registry = new SettingsRegistry();
        MainSettingsPackage::moduleSections(
            $registry,
            app(SurfaceRegistry::class),
            static fn(string $permission): bool => user()->can($permission),
            only: $owner,
        );

        return $registry;
    }

    /** The module has a settings page, whoever may open it. */
    public static function hasPage(string $key, ?callable $ownerOf = null): bool
    {
        $registry = new SettingsRegistry();
        MainSettingsPackage::moduleSections(
            $registry,
            app(SurfaceRegistry::class),
            static fn(): bool => true,
            $ownerOf,
            $key,
        );

        foreach ($registry->sections() as $section) {
            if (
                $section->owner === $key
                && $section->onModulePage()
                && ( $registry->definitionsFor($section->id) !== [] || $section->actions !== [] )
            ) {
                return true;
            }
        }

        return false;
    }

    /** Cheap pre-check before the registry is built: the module registers a settings provider. */
    private static function declaresSettings(string $owner): bool
    {
        foreach (app(SurfaceRegistry::class)->providers(SurfaceKeys::ADMIN_SETTINGS) as $provider) {
            if (self::ownerOf($provider) === $owner) {
                return true;
            }
        }

        return false;
    }

    /** "Settings" of a module: its own settings page when it has one, else what module.json names. */
    public static function moduleHref(ModuleInformation $module, PageContext $ctx): string
    {
        return self::moduleSections(app(SettingsRegistry::class), $module->key, $ctx) !== []
            ? self::modulePath($module->key)
            : $module->settings;
    }
}
