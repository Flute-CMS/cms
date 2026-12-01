<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Http;

use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;

/**
 * A page Studio does not own (a module or a core screen renders it from its own views): which installed
 * module answered the route, read from the controller's namespace and the module's providers, and the
 * admin screen its `module.json` names as `settings`.
 */
final class StudioForeignPage
{
    /**
     * `missing` is the address when nothing answers there yet (`StudioMissingPage`): the editor offers to create it.
     *
     * @return array{path: string, section: string, settings: string, missing: string}
     */
    public static function describe(): array
    {
        $module = self::module(self::controller());

        return [
            'missing' => StudioMissingPage::here() ?? '',
            'path' => request()->getPathInfo() ?: '/',
            'section' => $module?->title() ?? '',
            'settings' => $module !== null && $module->settings !== '' && user()->can('admin')
                ? (string) url(ltrim($module->settings, '/'))
                : '',
        ];
    }

    /** @mago-ignore analysis:mixed-assignment — a route action is a class@method string or [class, method] */
    private static function controller(): string
    {
        $action = router()->getCurrentRoute()?->getAction();
        $class = is_array($action) ? $action[0] ?? '' : $action;

        return is_string($class) ? ( strtok($class, '@') ?: '' ) : '';
    }

    private static function module(string $class): ?ModuleInformation
    {
        if ($class === '') {
            return null;
        }

        foreach (app(ModuleManager::class)->getActive() as $module) {
            foreach ($module->providers as $provider) {
                $root = self::root((string) $provider);

                if ($root !== '' && str_starts_with($class, $root . '\\')) {
                    return $module;
                }
            }
        }

        return null;
    }

    /** `Vendor\Group\Name\Providers\NameProvider` → `Vendor\Group\Name`: the module's namespace root. */
    private static function root(string $provider): string
    {
        $space = substr($provider, 0, (int) strrpos($provider, '\\'));

        return str_ends_with($space, '\\Providers') ? substr($space, 0, -10) : $space;
    }
}
