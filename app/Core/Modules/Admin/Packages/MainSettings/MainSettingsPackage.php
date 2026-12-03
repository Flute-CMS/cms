<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings;

use Flute\Admin\Packages\MainSettings\Listeners\SettingsSearchListener;
use Flute\Admin\Packages\MainSettings\Services\CoreSettingsProvider;
use Flute\Admin\Packages\MainSettings\Support\SettingsPlacement;
use Flute\Admin\Packages\MainSettings\Surfaces\FluteKeySurface;
use Flute\Admin\Packages\Search\Events\AdminSearchEvent;
use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Admin\UI\Settings\SettingsProviderInterface;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;

class MainSettingsPackage extends AbstractAdminPackage
{
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');

        $this->loadViews('Resources/views', 'admin-main-settings');

        $this->registerScss('Resources/assets/scss/main-settings.scss');

        $this->loadTranslations('Resources/lang');

        // Built on first use (the container keeps the result): sections query roles
        // and build ~300 definitions, which no plain admin request needs.
        app()->bind(SettingsRegistry::class, static function (): SettingsRegistry {
            $registry = new SettingsRegistry();
            ( new CoreSettingsProvider() )->register($registry);

            self::moduleSections(
                $registry,
                app(SurfaceRegistry::class),
                static fn(string $permission): bool => user()->can($permission),
            );

            return $registry;
        });
        app(AdminSurfaceRegistry::class)->register(new FluteKeySurface());

        events()->addListener(AdminSearchEvent::NAME, [SettingsSearchListener::class, 'handle']);
    }

    /**
     * Module sections join the core's; one with a permission is shown and saved only to its holders.
     *
     * @param callable(string): bool $can
     * @param (callable(object): string)|null $ownerOf module key of a provider, '' for the core
     * @param ?string $only the providers of this module alone
     */
    public static function moduleSections(
        SettingsRegistry $registry,
        SurfaceRegistry $surfaces,
        callable $can,
        ?callable $ownerOf = null,
        ?string $only = null,
    ): void {
        $ownerOf ??= SettingsPlacement::ownerOf(...);

        foreach ($surfaces->providersAs(
            SurfaceKeys::ADMIN_SETTINGS,
            SettingsProviderInterface::class,
            $can,
        ) as $provider) {
            if ($only !== null && $ownerOf($provider) !== $only) {
                continue;
            }
            $known = array_map(static fn($section): string => $section->id, $registry->sections());
            $provider->register($registry);

            $permission = (string) $surfaces->permissionOf(SurfaceKeys::ADMIN_SETTINGS, $provider);
            $owner = null;
            foreach ($registry->sections() as $section) {
                if (in_array($section->id, $known, true)) {
                    continue;
                }
                if ($permission !== '' && $section->permission === '') {
                    $section->permission($permission);
                }
                if ($section->owner === '') {
                    $section->owner($owner ??= $ownerOf($provider));
                }
            }
        }
    }

    public function getPermissions(): array
    {
        return ['admin', 'admin.system'];
    }

    public function getPriority(): int
    {
        return 2;
    }
}
