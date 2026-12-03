<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use Flute\Core\Events\ResponseEvent;
use Flute\Core\Events\UserChangedEvent;
use Flute\Core\Events\UserRolesChangedEvent;
use Flute\Core\Listeners\DiscordRolesListener;
use Flute\Core\Listeners\UserChangeResponseListener;
use Flute\Core\Services\UserNameRenderer;
use Flute\Core\Services\UserService;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Support\UserData;
use Throwable;

class UserServiceProvider extends AbstractServiceProvider
{
    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            UserService::class => \DI\autowire(),
            UserNameRenderer::class => \DI\create(),
            'user' => \DI\get(UserService::class),
        ]);
    }

    public function boot(\DI\Container $container): void
    {
        if (!is_installed()) {
            return;
        }

        if (!$container->has(\Cycle\ORM\ORMInterface::class)) {
            try {
                if ($container->has(\Flute\Core\Database\DatabaseConnection::class)) {
                    $container->get(\Flute\Core\Database\DatabaseConnection::class)->recompileIfNeeded(true);
                }
            } catch (Throwable $e) {
                if (function_exists('logs')) {
                    logs('database')->warning(
                        'UserServiceProvider: ORM not available during boot: ' . $e->getMessage(),
                    );
                }
            }
        }

        if (!$container->has(\Cycle\ORM\ORMInterface::class)) {
            if (function_exists('logs')) {
                logs('database')->warning('UserServiceProvider: skipping user init because ORMInterface is missing');
            }

            return;
        }

        // Lazy: do not eagerly initialize user — let it happen on first access

        // CLI too: lapsed grants are removed by the scheduler.
        $container->get('events')->addListener(UserRolesChangedEvent::NAME, [DiscordRolesListener::class, 'handle']);

        // What a page keeps about an account (UserData) is renewed whenever the account or its roles change.
        $container->get(
            'events',
        )->addListener(UserChangedEvent::NAME, static fn(UserChangedEvent $event) => UserData::changed(
            (int) ( $event->getUser()->id ?? 0 ),
        ));
        $container->get(
            'events',
        )->addListener(UserRolesChangedEvent::NAME, static fn(UserRolesChangedEvent $event) => UserData::changed(
            (int) ( $event->user->id ?? 0 ),
        ));
        // "Playing now" on a profile follows a session opening and closing on a game server.
        $container->get(
            'events',
        )->addListener(\Flute\Core\Players\Events\PlayerSessionStarted::NAME, static fn(\Flute\Core\Players\Events\PlayerSessionStarted $event) => UserData::playersChanged($event->playerId));
        $container->get(
            'events',
        )->addListener(\Flute\Core\Players\Events\PlayerSessionEnded::NAME, static fn(\Flute\Core\Players\Events\PlayerSessionEnded $event) => UserData::playersChanged($event->playerId));

        if (!is_cli()) {
            $events = $container->get('events');
            $userChangeListener = $container->get(UserChangeResponseListener::class);

            $events->addListener(UserChangedEvent::NAME, [$userChangeListener, 'onUserChanged']);
            $events->addDeferredListener(ResponseEvent::NAME, [$userChangeListener, 'onResponse']);
            // Players a game server reported this request: their accounts renewed in one read (a resident worker never shuts down).
            $events->addListener(ResponseEvent::NAME, static fn() => UserData::flushPlayers());
            // A visitor who did something (a post, a purchase, a claim) may have changed what their own name,
            // badges and profile tabs show: every write they make renews it.
            $events->addListener(ResponseEvent::NAME, static function (ResponseEvent $event): void {
                $request = request();
                if ($request->isMethodSafe() || $event->getResponse()->getStatusCode() >= 400) {
                    return;
                }
                $id = user()->getCurrentUser()->id ?? 0;
                if ($id > 0) {
                    UserData::changed($id);
                }
            });
        }
    }
}
