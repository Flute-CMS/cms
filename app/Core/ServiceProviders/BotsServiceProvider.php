<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use DI\ContainerBuilder;
use Flute\Core\Bots\BotCommands;
use Flute\Core\Bots\Commands\HelpCommand;
use Flute\Core\Bots\Commands\MeCommand;
use Flute\Core\Bots\Commands\OnlineCommand;
use Flute\Core\Bots\Controllers\DiscordController;
use Flute\Core\Bots\Discord\DiscordChannel;
use Flute\Core\Moderation\Bots\InboxCommand;
use Flute\Core\Moderation\Bots\TakeCommand;
use Flute\Core\Modules\Notifications\NotificationChannels;
use Flute\Core\Modules\Payments\Bots\BalanceCommand;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;

class BotsServiceProvider extends AbstractServiceProvider
{
    public function register(ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            BotCommands::class => \DI\autowire(),
        ]);
    }

    public function boot(\DI\Container $container): void
    {
        $registry = $container->get(SurfaceRegistry::class);
        $registry->add(SurfaceKeys::BOT_COMMAND, HelpCommand::class);
        $registry->add(SurfaceKeys::BOT_COMMAND, MeCommand::class);
        $registry->add(SurfaceKeys::BOT_COMMAND, BalanceCommand::class);
        $registry->add(SurfaceKeys::BOT_COMMAND, OnlineCommand::class);
        $registry->add(SurfaceKeys::BOT_COMMAND, InboxCommand::class);
        $registry->add(SurfaceKeys::BOT_COMMAND, TakeCommand::class);

        $container->get(NotificationChannels::class)->register($container->get(DiscordChannel::class));

        if (is_installed()) {
            router()->registerAttributeRoutesFromClass(DiscordController::class);
        }
    }
}
