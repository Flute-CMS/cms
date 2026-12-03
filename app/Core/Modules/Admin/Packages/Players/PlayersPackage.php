<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Players;

use Flute\Admin\Packages\Players\Listeners\PlayerSearchListener;
use Flute\Admin\Packages\Players\Surfaces\PlayerActionSurface;
use Flute\Admin\Packages\Players\Surfaces\PlayerBalanceSurface;
use Flute\Admin\Packages\Players\Surfaces\PlayerBanSurface;
use Flute\Admin\Packages\Players\Surfaces\PlayerRoleSurface;
use Flute\Admin\Packages\Search\Events\AdminSearchEvent;
use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;
use Flute\Core\Players\Surfaces\AccountBlockBadge;
use Flute\Core\Players\Surfaces\AccountHistoryProvider;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;

/**
 * Players: the one list of people and the player page, the cross-module single view of a person.
 */
final class PlayersPackage extends AbstractAdminPackage
{
    public function initialize(): void
    {
        parent::initialize();

        $this->loadTranslations('Resources/lang');

        Support\PlayerCharts::register();
        $this->registerScss('Resources/assets/sass/players.scss');
        $this->loadRoutesFromFile('routes.php');

        events()->addListener(AdminSearchEvent::NAME, [PlayerSearchListener::class, 'handle']);
        $this->registerCoreSurfaces();

        $modals = app(AdminSurfaceRegistry::class);
        $modals->register(new PlayerActionSurface());
        $modals->register(new PlayerBalanceSurface());
        $modals->register(new PlayerRoleSurface());
        $modals->register(new PlayerBanSurface());
    }

    /**
     * The surface scanner only walks `app/Modules/*\/Surfaces`, so the core's own
     * player contributions are registered by hand — without them a site-only
     * account has no badge and an empty timeline.
     */
    private function registerCoreSurfaces(): void
    {
        $registry = app(SurfaceRegistry::class);
        $registry->add(SurfaceKeys::PLAYER_BADGE, AccountBlockBadge::class);
        $registry->add(SurfaceKeys::PLAYER_HISTORY, AccountHistoryProvider::class);
    }

    public function getPermissions(): array
    {
        return ['admin', 'admin.users.view'];
    }

    public function getPriority(): int
    {
        return 56;
    }
}
