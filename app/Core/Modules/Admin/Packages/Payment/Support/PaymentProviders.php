<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Support;

use Flute\Admin\Packages\Marketplace\Services\ModuleCategoryService;
use Flute\Admin\Packages\Marketplace\Support\MarketplaceCatalog;
use Flute\Core\Database\Entities\Currency;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Modules\Payments\Factories\PaymentDriverFactory;
use Flute\Core\Modules\Payments\Gateway\GatewayRegistry;
use Flute\Core\ModulesManager\ModuleManager;
use Throwable;

/**
 * What the admin can connect: installed drivers not used by a gateway yet, plus payment modules on disk or in the marketplace.
 * A module counts as a payment one when it ships an `Omnipay/` gateway, declares `"category": "payment"`, or the
 * catalogue classifier files it under payments; no provider is known by name.
 *
 * @phpstan-type ProviderCard array{key: string, name: string, host: string, methods: list<string>, logo: ?string, initial: string, source: 'local'|'market', status: string, regions: list<string>, more: string, downloads: int, search: string}
 */
final class PaymentProviders
{
    public const REGION_CIS = 'cis';

    public const REGION_WORLD = 'world';

    /** @var list<array<string, mixed>>|null the catalogue, once per request (reset by RequestScope) */
    private static ?array $catalog = null;

    /** Currencies of the Russian-speaking market: a shop charging in one is shown CIS providers first. */
    public const CIS_CURRENCIES = ['RUB', 'UAH', 'KZT', 'BYN', 'UZS', 'KGS', 'TJS', 'AMD', 'AZN', 'GEL', 'MDL'];

    /** Payment-method words in a provider's description → method key (`wizard.provider.methods.*`). */
    private const METHODS = [
        'cards' => '/(?<![\p{L}])(карт(а|ы|ой|ам|ами|у)?|cards?|visa|mastercard)(?![\p{L}])/iu',
        'sbp' => '/(?<![\p{L}])(сбп|sbp)(?![\p{L}])/iu',
        'crypto' => '/(?<![\p{L}])(crypto|крипт|usdt|btc|bitcoin)/iu',
        'wallets' => '/(?<![\p{L}])(кошел[её]к|кошельк|wallets?|qiwi)/iu',
    ];

    /** @return array<string, string> driver key => display name */
    public static function drivers(): array
    {
        $used = [];
        foreach (PaymentGateway::findAll() as $gateway) {
            $used[$gateway->adapter] = true;
        }

        $factory = app(PaymentDriverFactory::class);
        $drivers = [];
        foreach (array_keys($factory->getDrivers()) as $key) {
            $key = (string) $key;
            if (isset($used[$key])) {
                continue;
            }
            try {
                $name = $factory->make($key)->getName();
            } catch (Throwable) {
                $name = '';
            }
            $drivers[$key] = $name !== '' ? $name : $key;
        }

        foreach (app(GatewayRegistry::class)->nativeIds() as $id) {
            if (!isset($used[$id])) {
                $drivers[$id] ??= self::driverName($id);
            }
        }

        return $drivers;
    }

    /** @return list<string> every installed driver: legacy registration keys and gateway driver ids */
    public static function driverKeys(): array
    {
        return array_values(array_unique([
            ...array_map('strval', array_keys(app(PaymentDriverFactory::class)->getDrivers())),
            ...app(GatewayRegistry::class)->nativeIds(),
        ]));
    }

    /**
     * What the admin called the provider behind an invoice's adapter key ("SBP" → "СБП").
     *
     * @return array<string, string>
     */
    public static function gatewayNames(): array
    {
        $names = [];
        foreach (PaymentGateway::findAll() as $gateway) {
            $names[$gateway->adapter] = $gateway->name;
        }

        return $names;
    }

    public static function driverName(string $key): string
    {
        $definition = DriverFields::definition($key);
        if ($definition !== null) {
            return (string) __($definition->name);
        }

        $factory = app(PaymentDriverFactory::class);

        try {
            return $factory->hasDriver($key) ? ( $factory->make($key)->getName() ?: $key ) : $key;
        } catch (Throwable) {
            return $key;
        }
    }

    /**
     * Payment modules that are not running yet, the site's region first.
     *
     * @return list<ProviderCard>
     */
    public static function modules(bool $refresh = false): array
    {
        $manager = app(ModuleManager::class);
        $categories = new ModuleCategoryService();
        $catalog = self::catalog($refresh);
        $out = [];

        foreach ($manager->getModules() as $module) {
            if ($module->status === ModuleManager::ACTIVE) {
                continue;
            }
            $description = (string) __($module->description);
            $row = [
                'name' => $module->name,
                'key' => $module->key,
                'description' => $description,
                'category' => $module->category,
            ];
            $isPayment =
                is_dir(module_path($module->key, 'Omnipay'))
                || $categories->getModuleCategory($row) === ModuleCategoryService::CATEGORY_PAYMENT;
            if ($isPayment) {
                $market = self::findRow($catalog, $module->key);
                $out[$module->key] = self::card(
                    key: $module->key,
                    name: $module->title(),
                    description: $description,
                    source: 'local',
                    status: $module->status,
                    logo: $market['cover'] ?? null,
                    more: (string) url('/admin/modules/' . rawurlencode($module->key)),
                    downloads: (int) ( $market['downloads'] ?? 0 ),
                );
            }
        }

        foreach ($catalog as $row) {
            $key = (string) ( $row['key'] ?? '' );
            if (
                $key === ''
                || ( $row['category'] ?? '' ) !== ModuleCategoryService::CATEGORY_PAYMENT
                || isset($out[$key])
                || $manager->issetModule($key)
            ) {
                continue;
            }
            $out[$key] = self::card(
                key: (string) $row['slug'],
                name: (string) $row['name'],
                description: (string) ( $row['description'] ?? '' ),
                source: 'market',
                status: $row['isPaid'] ? 'paid' : 'free',
                logo: $row['cover'] ?? null,
                more: (string) url('/admin/marketplace/' . rawurlencode((string) $row['slug'])),
                downloads: (int) ( $row['downloads'] ?? 0 ),
            );
        }

        return self::sortByRegion(array_values($out), self::homeRegion());
    }

    /** The logo the installed driver ships, else the catalogue cover of its module (same key). */
    public static function logoFor(string $key): ?string
    {
        $own = app(GatewayRegistry::class)->logoUrl($key);
        if ($own !== null) {
            return $own;
        }

        $row = self::findRow(self::catalog(), $key);

        return is_string($row['cover'] ?? null) ? $row['cover'] : null;
    }

    /** Where the site takes money: its currencies (or the locale's default one) decide. */
    public static function homeRegion(): string
    {
        try {
            $codes = array_map(static fn(Currency $c): string => strtoupper($c->code), [...Currency::findAll()]);
        } catch (Throwable) {
            $codes = [];
        }
        $codes = $codes !== [] ? $codes : [GatewayAddDraft::defaultCurrency()];

        return array_intersect($codes, self::CIS_CURRENCIES) !== [] ? self::REGION_CIS : self::REGION_WORLD;
    }

    /**
     * Who a provider serves, read from its description: Cyrillic text = the
     * Russian-speaking market, Latin text = everyone else, both = both.
     *
     * ponytail: language as a proxy for region — a marketplace region field makes it exact.
     *
     * @return list<string>
     */
    public static function regions(string $description): array
    {
        $regions = [];
        foreach (preg_split('/\n{2,}/', trim($description)) ?: [] as $part) {
            if (preg_match('/\p{Cyrillic}/u', $part) === 1) {
                $regions[self::REGION_CIS] = true;
            } elseif (preg_match('/[A-Za-z]{3,}/', $part) === 1) {
                $regions[self::REGION_WORLD] = true;
            }
        }

        return $regions === [] ? [self::REGION_WORLD] : array_keys($regions);
    }

    /** @return list<string> method keys the description mentions */
    public static function methods(string $description): array
    {
        $found = [];
        foreach (self::METHODS as $key => $pattern) {
            if (preg_match($pattern, $description) === 1) {
                $found[] = $key;
            }
        }

        return $found;
    }

    /**
     * Home region first, then modules already on disk, then the most installed.
     *
     * @template T of array{regions: list<string>, source?: string, downloads?: int}
     * @param list<T> $cards
     * @return list<T>
     */
    public static function sortByRegion(array $cards, string $home): array
    {
        usort(
            $cards,
            static fn(array $a, array $b): int => (
                [
                    in_array($home, $b['regions'], true),
                    ( $b['source'] ?? '' ) === 'local',
                    $b['downloads'] ?? 0,
                ] <=> [
                    in_array($home, $a['regions'], true),
                    ( $a['source'] ?? '' ) === 'local',
                    $a['downloads'] ?? 0,
                ]
            ),
        );

        return $cards;
    }

    /**
     * @param 'local'|'market' $source
     * @return ProviderCard
     */
    private static function card(
        string $key,
        string $name,
        string $description,
        string $source,
        string $status,
        ?string $logo,
        string $more,
        int $downloads,
    ): array {
        $categories = new ModuleCategoryService();

        return [
            'key' => $key,
            'name' => $name,
            'host' => self::host($description),
            'methods' => self::methods($description),
            'logo' => $logo,
            'initial' => mb_strtoupper(mb_substr($name !== '' ? $name : '?', 0, 1)),
            'source' => $source,
            'status' => $status,
            'regions' => self::regions($description),
            'more' => $more,
            'downloads' => $downloads,
            'search' => mb_strtolower($name . ' ' . $key . ' ' . $categories->getLocalizedDescription($description)),
        ];
    }

    /** Whether the marketplace answered this request (it always lists modules, so empty = no answer). */
    public static function catalogAnswered(): bool
    {
        return self::catalog() !== [];
    }

    /** The provider's own site named in its description ("pally.info"), '' when none. */
    public static function host(string $description): string
    {
        if (preg_match('#https?://(?:www\.)?([a-z0-9.-]+\.[a-z]{2,})#i', $description, $m) !== 1) {
            return '';
        }
        $host = strtolower($m[1]);

        // Links to Flute itself (docs, the marketplace) say nothing about the provider.
        return str_contains($host, 'flute-cms.') || str_contains($host, 'github.') ? '' : $host;
    }

    /** @return list<array<string, mixed>> */
    private static function catalog(bool $refresh = false): array
    {
        if ($refresh || self::$catalog === null) {
            try {
                self::$catalog = ( new MarketplaceCatalog() )->all($refresh);
            } catch (Throwable) {
                self::$catalog = [];
            }
        }

        return self::$catalog;
    }

    /**
     * @param list<array<string, mixed>> $catalog
     * @return array<string, mixed>|null
     */
    private static function findRow(array $catalog, string $key): ?array
    {
        foreach ($catalog as $row) {
            if (strcasecmp((string) $row['key'], $key) === 0 || strcasecmp((string) $row['slug'], $key) === 0) {
                return $row;
            }
        }

        return null;
    }
}
