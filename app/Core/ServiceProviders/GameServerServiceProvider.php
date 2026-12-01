<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use Flute\Core\Api\GameLink\Menu\CoreMenuContributor;
use Flute\Core\Controllers\VisitorCountryController;
use Flute\Core\Players\Surfaces\PlaytimeCardLine;
use Flute\Core\Players\Surfaces\SteamAccountCardLine;
use Flute\Core\Players\Surfaces\SteamBansCardLine;
use Flute\Core\Rcon\RconService;
use Flute\Core\ServerQuery\ServerQueryService;
use Flute\Core\Servers\Adapters\Cs2Adapter;
use Flute\Core\Servers\GameActions;
use Flute\Core\Servers\GameAdapterResolver;
use Flute\Core\Servers\RankPack;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Support\IconPacks;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;

/**
 * Explicit bindings for the game query, RCON and API clients, so compiled DI graphs always resolve them.
 */
class GameServerServiceProvider extends AbstractServiceProvider
{
    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            ServerQueryService::class => \DI\autowire(),
            RconService::class => \DI\autowire(),
            Cs2Adapter::class => \DI\autowire(),
            GameAdapterResolver::class => \DI\autowire(),
            GameActions::class => \DI\autowire(),
            IconPacks::class => \DI\autowire(),
        ]);
    }

    public function boot(\DI\Container $container): void
    {
        // Core-shipped drivers register imperatively (the scanner only walks
        // module Surfaces/ dirs); the class-string stays lazy until first use.
        $surfaces = $container->get(SurfaceRegistry::class);
        $surfaces->add(SurfaceKeys::GAME_ADAPTER, Cs2Adapter::class);
        $surfaces->add(SurfaceKeys::LINK_MENU_CONTRIBUTOR, CoreMenuContributor::class, -100);
        $surfaces->add(SurfaceKeys::PLAYER_CARD_LINE, PlaytimeCardLine::class);
        $surfaces->add(SurfaceKeys::PLAYER_CARD_LINE, SteamAccountCardLine::class);
        $surfaces->add(SurfaceKeys::PLAYER_CARD_LINE, SteamBansCardLine::class);

        $container->get(IconPacks::class)->register(RankPack::kind());

        if (!is_cli()) {
            router()->registerAttributeRoutesFromClass(VisitorCountryController::class);
        }
    }
}
