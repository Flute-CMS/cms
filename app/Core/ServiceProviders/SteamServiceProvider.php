<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use Flute\Core\Auth\SocialApis;
use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Integrations\ExternalApi;
use Flute\Core\Integrations\ExternalApiRegistry;
use Flute\Core\Integrations\Market\MarketPriceRefresh;
use Flute\Core\Integrations\Steam\SteamApi;
use Flute\Core\Integrations\Steam\SteamKeys;
use Flute\Core\Scheduler\TaskScheduler;
use Flute\Core\Servers\MapPictures;
use Flute\Core\Services\SteamService;
use Flute\Core\Support\AbstractServiceProvider;
use Psr\Container\ContainerInterface;
use Throwable;

class SteamServiceProvider extends AbstractServiceProvider
{
    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            SteamKeys::class => \DI\factory(
                static fn(): SteamKeys => new SteamKeys(static fn(): array => [
                    (string) config('app.steam_api', ''),
                    ...array_values(array_map(strval(...), (array) config('app.steam_api_keys', []))),
                ]),
            ),
            ExternalApiRegistry::class => \DI\factory(static function (ContainerInterface $container): ExternalApiRegistry {
                $registry = new ExternalApiRegistry((array) config('resilience.http.services', []));

                SteamApi::register(
                    $registry,
                    static fn(): string => (string) config('app.steam_api', ''),
                    self::steamProxy(...),
                    $container->get(SteamKeys::class),
                );
                MarketPriceRefresh::register($registry);
                SocialApis::register($registry);
                MapPictures::register($registry);

                return $registry;
            }),
            ExternalApi::class => \DI\factory(
                static fn(ContainerInterface $container): ExternalApi => new ExternalApi(
                    $container->get(ExternalApiRegistry::class),
                    ip: self::visitorIp(...),
                ),
            ),
            SteamService::class => \DI\factory(static function (ContainerInterface $container): SteamService {
                $config = (array) config('steam', []);
                $summary = (int) config('app.steam_cache_duration', 604800);
                $config['ttl'] = (array) ( $config['ttl'] ?? [] ) + ['summary' => $summary, 'vanity' => $summary];

                return new SteamService(
                    (string) config('app.steam_api', ''),
                    $container->get(ExternalApi::class),
                    $config,
                );
            }),
            'steam' => \DI\get(SteamService::class),
        ]);
    }

    public function boot(\DI\Container $container): void
    {
        if (!function_exists('is_installed') || !is_installed()) {
            return;
        }
        // Idle until a module declares the game whose prices it shows.
        $container
            ->get(TaskScheduler::class)
            ->add('core.market-prices', [MarketPriceRefresh::class, 'scheduled'])
            ->everyMinutes(5)
            ->label('admin-diagnostics.scheduler.tasks.market_prices');
    }

    /** The proxy of the Steam sign-in provider, used when the outbound settings name none. */
    private static function steamProxy(): ?string
    {
        static $proxy = false;

        if ($proxy === false) {
            try {
                $social = SocialNetwork::findOne(['key' => 'Steam']) ?? SocialNetwork::findOne(['key' => 'HttpsSteam']);
                $proxy = $social?->getProxy();
            } catch (Throwable) {
                $proxy = null;
            }
        }

        return $proxy;
    }

    /** Who the per-IP limit of a cache miss applies to: a visitor, never the console or an administrator. */
    private static function visitorIp(): ?string
    {
        if (is_cli()) {
            return null;
        }

        try {
            if (user()->can('admin')) {
                return null;
            }
        } catch (Throwable) { // @mago-expect lint:no-empty-catch-clause
            // No session yet: an anonymous visitor.
        }

        try {
            return request()->ip();
        } catch (Throwable) {
            return null;
        }
    }
}
