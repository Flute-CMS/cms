<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Marketplace\Support;

use Flute\Admin\UI\Onboarding\Docs;
use Flute\Core\Platform\Client\PlatformClient;

/**
 * A product's catalogue page from the platform, reduced to what the module page draws. The answer is untrusted:
 * text is cut to the catalogue limits, and media are kept only from a platform host.
 */
final class MarketPage
{
    /** A site's saved config/platform.php may predate the key, so the default lives here too. */
    public const MEDIA_HOSTS = ['cdn.flute-cms.com'];

    private const LOOPBACK = ['127.0.0.1', '::1', 'localhost'];

    private const FEATURES = 12;

    private const CONDITIONS = 8;

    private const VERSIONS = 10;

    private const SLUG = '~^[a-z0-9][a-z0-9_-]{0,63}$~';

    /**
     * @param array<array-key, mixed> $raw the decoded answer of GET /v2/catalog/{slug}
     * @param list<string> $mediaHosts hosts the platform serves media from, besides its own
     * @return array{
     *     summary: string,
     *     about: string,
     *     features: list<array{title: string, text: string, docs: ?string, media: ?array{type: string, url: string, webm: ?string, poster: ?string}}>,
     *     conditions: list<array{text: string, docs: ?string}>,
     *     requires: array{flute: string, php: string, modules: array<string, string>},
     *     suggests: list<array{slug: string, name: string, constraint: string}>,
     *     versions: list<array{version: string, date: string, changes: string}>,
     * }
     */
    public static function from(array $raw, string $lang, string $apiBase, array $mediaHosts): array
    {
        $market = self::map($raw['market'] ?? null);
        $locales = self::map($market['locales'] ?? null);
        $requires = self::map($raw['requires'] ?? null);
        $copy = [];
        $code = 'en';
        foreach (array_unique([$lang, 'en', 'ru', ...array_map(strval(...), array_keys($locales))]) as $candidate) {
            $locale = self::map($locales[$candidate] ?? null);
            if (self::text($locale['summary'] ?? null, 160) !== '') {
                [$copy, $code] = [$locale, $candidate];
                break;
            }
        }

        $hosts = self::hosts($apiBase, $mediaHosts);
        $features = [];
        foreach (array_slice(self::items($copy['features'] ?? null), 0, self::FEATURES) as $feature) {
            $title = self::text($feature['title'] ?? null, 80);
            $text = self::text($feature['text'] ?? null, 280);
            if ($title !== '' && $text !== '') {
                $features[] = [
                    'title' => $title,
                    'text' => $text,
                    'docs' => self::docs($feature['docs'] ?? null, $code),
                    'media' => self::media(self::map($feature['media'] ?? null), $hosts),
                ];
            }
        }

        $conditions = [];
        foreach (array_slice(self::items($copy['needs'] ?? null), 0, self::CONDITIONS) as $need) {
            $text = self::text($need['text'] ?? null, 200);
            if ($text !== '') {
                $conditions[] = ['text' => $text, 'docs' => self::docs($need['docs'] ?? null, $code)];
            }
        }

        return [
            'summary' => self::text($copy['summary'] ?? null, 160),
            'about' => self::text($copy['about'] ?? null, 1500),
            'features' => $features,
            'conditions' => $conditions,
            'requires' => [
                'flute' => self::text($requires['flute'] ?? null, 40),
                'php' => self::text($requires['php'] ?? null, 40),
                'modules' => self::modules($requires['modules'] ?? null),
            ],
            'suggests' => self::suggests($raw['suggests'] ?? null),
            'versions' => self::versions($raw['versions'] ?? null),
        ];
    }

    /**
     * A picture of the catalogue, kept only when a platform host serves it over a secure address.
     *
     * @param list<string> $mediaHosts
     */
    public static function picture(mixed $url, string $apiBase, array $mediaHosts): ?string
    {
        return self::mediaUrl($url, self::hosts($apiBase, $mediaHosts));
    }

    /** @return list<string> */
    public static function configuredHosts(): array
    {
        return array_values(array_filter((array) config('platform.media_hosts', self::MEDIA_HOSTS), is_string(...)));
    }

    /** @return array<array-key, mixed> */
    private static function map(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /** @return list<array<array-key, mixed>> */
    private static function items(mixed $value): array
    {
        return array_values(array_filter(is_array($value) ? $value : [], is_array(...)));
    }

    private static function text(mixed $value, int $max): string
    {
        return is_string($value) ? mb_substr(trim($value), 0, $max) : '';
    }

    private static function docs(mixed $path, string $lang): ?string
    {
        return is_string($path) && preg_match('~^[a-z0-9_-]+(/[a-z0-9_-]+)*(#[a-z0-9_-]+)?$~i', $path) === 1
            ? Docs::url($path, $lang)
            : null;
    }

    /**
     * @param array<array-key, mixed> $media
     * @param list<string> $hosts
     * @return array{type: string, url: string, webm: ?string, poster: ?string}|null
     */
    private static function media(array $media, array $hosts): ?array
    {
        $url = self::mediaUrl($media['url'] ?? null, $hosts);
        $type = $media['type'] ?? null;
        if ($url === null || $type !== 'image' && $type !== 'video') {
            return null;
        }

        if ($type === 'image') {
            return ['type' => 'image', 'url' => $url, 'webm' => null, 'poster' => null];
        }

        // Without a poster the clip would be a blank frame until it scrolls into view.
        $poster = self::mediaUrl($media['poster'] ?? null, $hosts);

        return (
            $poster === null
                ? null
                : [
                    'type' => 'video',
                    'url' => $url,
                    'webm' => self::mediaUrl($media['webm'] ?? null, $hosts),
                    'poster' => $poster,
                ]
        );
    }

    /** @param list<string> $hosts */
    private static function mediaUrl(mixed $url, array $hosts): ?string
    {
        if (!is_string($url) || strlen($url) > 2048 || !PlatformClient::isSecureUrl($url)) {
            return null;
        }

        $parts = parse_url($url);
        if (!is_array($parts) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        return in_array(trim(strtolower($parts['host'] ?? ''), '[]'), $hosts, true) ? $url : null;
    }

    /**
     * The API's own host, the configured media hosts, and loopback while the API itself is on loopback (a dev stand).
     *
     * @param list<string> $configured
     * @return list<string>
     */
    private static function hosts(string $apiBase, array $configured): array
    {
        $api = trim(strtolower((string) parse_url($apiBase, PHP_URL_HOST)), '[]');
        $hosts = array_map(static fn(string $host): string => strtolower(trim($host)), $configured);
        $hosts[] = $api;

        return array_values(array_filter(
            in_array($api, self::LOOPBACK, true) ? [...$hosts, ...self::LOOPBACK] : $hosts,
            static fn(string $host): bool => $host !== '',
        ));
    }

    /** @return array<string, string> */
    private static function modules(mixed $value): array
    {
        $modules = [];
        foreach (is_array($value) ? $value : [] as $slug => $constraint) {
            if (is_string($slug) && preg_match(self::SLUG, $slug) === 1 && is_string($constraint)) {
                $modules[$slug] = self::text($constraint, 40);
            }
        }

        return $modules;
    }

    /** @return list<array{slug: string, name: string, constraint: string}> */
    private static function suggests(mixed $value): array
    {
        $suggests = [];
        foreach (self::items($value) as $item) {
            $slug = $item['slug'] ?? null;
            $name = self::text($item['name'] ?? null, 80);
            if (is_string($slug) && preg_match(self::SLUG, $slug) === 1 && $name !== '') {
                $suggests[] = [
                    'slug' => $slug,
                    'name' => $name,
                    'constraint' => self::text($item['constraint'] ?? null, 40),
                ];
            }
        }

        return $suggests;
    }

    /** @return list<array{version: string, date: string, changes: string}> */
    private static function versions(mixed $value): array
    {
        $versions = [];
        foreach (array_slice(self::items($value), 0, self::VERSIONS) as $item) {
            $version = $item['version'] ?? null;
            if (is_string($version) && preg_match('~^[0-9A-Za-z.+-]{1,40}$~', $version) === 1) {
                $date = self::text($item['released_at'] ?? null, 40);
                $versions[] = [
                    'version' => $version,
                    'date' => $date !== '' && strtotime($date) !== false ? $date : '',
                    'changes' => self::text($item['changelog_md'] ?? null, 20000),
                ];
            }
        }

        return $versions;
    }
}
