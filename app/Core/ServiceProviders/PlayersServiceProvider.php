<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use DI\ContainerBuilder;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Modules\Auth\Events\SocialProviderAddedEvent;
use Flute\Core\Modules\Auth\Events\UserRegisteredEvent;
use Flute\Core\Players\Controllers\PlayerPageController;
use Flute\Core\Players\HomeSlotResolver;
use Flute\Core\Players\PlayerAccountLinker;
use Flute\Core\Players\PlayerBackfill;
use Flute\Core\Players\PlayerCard;
use Flute\Core\Players\PlayerMergeService;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\PlayerTimeline;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Surfaces\QuickActionSurface;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Core\Surfaces\SurfaceScanner;
use Flute\Core\Wire\WireRegistry;

class PlayersServiceProvider extends AbstractServiceProvider
{
    public function register(ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            SurfaceRegistry::class => static fn(): SurfaceRegistry => new SurfaceRegistry(
                static fn(string $class): object => function_exists('app') ? app($class) : new $class(),
            ),
            SurfaceScanner::class => \DI\autowire(),
            PlayerService::class => \DI\autowire(),
            PlayerTimeline::class => \DI\autowire(),
            PlayerCard::class => \DI\autowire(),
            PlayerMergeService::class => \DI\autowire(),
            PlayerBackfill::class => \DI\autowire(),
            PlayerAccountLinker::class => \DI\autowire(),
            HomeSlotResolver::class => \DI\autowire(),
        ]);
    }

    /** A new site account is a player right away — the list and merge need the row. */
    public function boot(\DI\Container $container): void
    {
        events()->addListener(UserRegisteredEvent::NAME, static fn(UserRegisteredEvent $event) => app(PlayerAccountLinker::class)->onRegistered(
            $event,
        ));
        events()->addListener(SocialProviderAddedEvent::NAME, static fn(SocialProviderAddedEvent $event) => app(PlayerAccountLinker::class)->onSocialBound(
            $event,
        ));

        if (!is_installed()) {
            return;
        }

        router()->registerAttributeRoutesFromClass(PlayerPageController::class);

        if ($container->has(WireRegistry::class)) {
            $container->get(WireRegistry::class)->register(
                new QuickActionSurface(PlayerCard::ACTIONS_SURFACE, static function (PageContext $context): array {
                    $id = (int) $context->input('player', 0);
                    $player = $id > 0 ? Player::findByPK($id) : null;

                    return (
                        $player instanceof Player
                            ? app(PlayerCard::class)->runnable($player, user()->getCurrentUser())
                            : []
                    );
                }),
            );
        }
    }
}
