<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Marketplace\Services;

use Flute\Admin\Packages\Marketplace\Support\MarketPage;
use Flute\Core\Platform\Client\PlatformClient;
use Flute\Core\Platform\Storage\PlatformInstallationStore;

/**
 * The platform's catalogue in the raw shape the marketplace screens already read.
 * A platform slug is the module key in lower case; the product name is only a title.
 */
final class PlatformCatalogSource
{
    private const LIMIT = 200;

    /** Platform tag => storefront category; the first tag listed here wins. */
    private const CATEGORIES = [
        'payments' => ModuleCategoryService::CATEGORY_PAYMENT,
        'shop' => ModuleCategoryService::CATEGORY_SHOP,
        'servers' => ModuleCategoryService::CATEGORY_GAME,
        'stats' => ModuleCategoryService::CATEGORY_GAME,
        'gameplay' => ModuleCategoryService::CATEGORY_GAME,
        'community' => ModuleCategoryService::CATEGORY_CONTENT,
        'admin' => ModuleCategoryService::CATEGORY_UTILITY,
        'integration' => ModuleCategoryService::CATEGORY_UTILITY,
    ];

    public function __construct(
        private readonly PlatformClient $client,
        private readonly PlatformInstallationStore $store,
    ) {
    }

    /** A key alone opens nothing: the catalogue and its packages are for a site bound to the platform. */
    public static function connected(): bool
    {
        return app(PlatformInstallationStore::class)->isActivated();
    }

    public function active(): bool
    {
        return $this->store->isActivated();
    }

    /**
     * @param 'module'|'theme' $type
     * @return list<array<string, mixed>>
     */
    public function rows(string $type): array
    {
        $page = $this->client->catalog([
            'type' => $type,
            'channel' => (string) config('platform.channel', 'stable'),
            'limit' => self::LIMIT,
            'lang' => app()->getLang(),
        ]);

        // The cabinet's market opens a product by `module` and picks the site by `site`.
        $market = rtrim((string) config('platform.cabinet_url', ''), '/') . '/market?';
        $site = $this->store->entitlements()['site_public_id'] ?? null;
        $apiBase = (string) config('platform.api_base_url', '');
        $mediaHosts = MarketPage::configuredHosts();
        $rows = [];
        foreach (is_array($page['items'] ?? null) ? $page['items'] : [] as $entry) {
            $row = is_array($entry) ? self::row($entry, $apiBase, $mediaHosts) : null;
            // A product nobody released yet has nothing to install.
            if ($row !== null && $row['currentVersion'] !== '') {
                $row['marketUrl'] =
                    $market
                    . http_build_query(array_filter([
                        'module' => $row['slug'],
                        'site' => is_string($site) ? $site : null,
                    ]));
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * The product's own catalogue page, raw and untrusted: MarketPage::from() reads it.
     *
     * @return array<array-key, mixed>
     */
    public function page(string $slug): array
    {
        return $this->client->catalogPage($slug);
    }

    /**
     * @param array<string, mixed> $entry
     * @param list<string> $mediaHosts
     * @return array<string, mixed>|null
     */
    public static function row(array $entry, string $apiBase = '', array $mediaHosts = []): ?array
    {
        $product = is_array($entry['product'] ?? null) ? $entry['product'] : [];
        $slug = (string) ( $product['slug'] ?? '' );
        if ($slug === '') {
            return null;
        }

        $latest = is_array($entry['latest'] ?? null) ? $entry['latest'] : [];
        $cents = (int) ( $entry['price_cents'] ?? 0 );
        $paid = !empty($product['license_required']) || $cents > 0;
        $tags = array_values(array_filter((array) ( $product['tags'] ?? [] ), 'is_string'));
        $card = is_array($entry['card'] ?? null) ? $entry['card'] : [];
        $summary = is_string($card['summary'] ?? null) ? trim($card['summary']) : '';
        $categories = array_intersect_key(self::CATEGORIES, array_flip($tags));

        return [
            'slug' => $slug,
            'key' => $slug,
            'name' => (string) ( $product['name'] ?? $slug ),
            'description' => $summary !== '' ? $summary : (string) ( $product['description'] ?? '' ),
            'tags' => $tags,
            'category' => reset($categories) ?: '',
            'author' => (string) ( $entry['author'] ?? '' ),
            'community' => ( $entry['community'] ?? false ) === true,
            'primaryImage' =>
                MarketPage::picture($card['cover'] ?? null, $apiBase, $mediaHosts) ?? $product['icon_url'] ?? null,
            'currentVersion' => (string) ( $latest['version'] ?? '' ),
            'releasedAt' => (string) ( $latest['released_at'] ?? '' ),
            'downloadCount' => (int) ( $entry['installs_count'] ?? 0 ),
            'isPaid' => $paid,
            'price' => $cents > 0 ? $cents / 100 : null,
            'currency' => '₽',
            'encoded' => ( $product['ioncube_enabled'] ?? false ) === true,
            'requires' => array_filter([
                'php' => self::atLeast($latest['min_php_version'] ?? null),
                'flute' => self::atLeast($latest['min_cms_version'] ?? null),
            ]),
        ];
    }

    /**
     * @param array<array-key, mixed> $rows
     * @return array<string, mixed>
     */
    public static function find(array $rows, string $slug): array
    {
        foreach ($rows as $row) {
            if (is_array($row) && strcasecmp((string) ( $row['slug'] ?? '' ), $slug) === 0) {
                return $row;
            }
        }

        return [];
    }

    /**
     * The list carries the latest release only; the product page adds the release notes.
     *
     * @param array<string, mixed> $row
     * @return list<array{version: string, date: string}>
     */
    public static function versions(array $row): array
    {
        $version = (string) ( $row['currentVersion'] ?? '' );

        return $version === '' ? [] : [['version' => $version, 'date' => (string) ( $row['releasedAt'] ?? '' )]];
    }

    private static function atLeast(mixed $version): ?string
    {
        return is_string($version) && $version !== '' ? '>=' . $version : null;
    }
}
