<?php

declare(strict_types = 1);

namespace Flute\Core\Servers;

use Flute\Core\Cache\SWRQueue;
use Flute\Core\Integrations\ExternalApi;
use Flute\Core\Integrations\ExternalApiRegistry;
use Flute\Core\Queue\QueueService;
use Flute\Core\Resilience\Locks;
use Flute\Core\Resilience\OutboundHttp;
use Flute\Core\ServerQuery\GameCatalog;
use Flute\Core\Support\Media\ImagePixels;
use Throwable;

/**
 * The picture of a map a game server reports: the engine's own set (`assets/img/maps/<mod>/`), else a preview
 * from the Steam Workshop or GameBanana kept as WebP under `assets/uploads/maps/`. A miss is fetched by a queue worker or after the response.
 */
final class MapPictures
{
    // Not under img/cache: cache:clear empties that, and every picture would be fetched from the sites again.
    public const DIR = 'assets/uploads/maps/';

    private const POOL = 'assets/img/maps/';

    private const TTL = 2_592_000;

    private const RETRY = 3600;

    private const WIDTH = 1000;

    private const MIN_WIDTH = 800;

    private const MAX_BYTES = 8_388_608;

    private const HOSTS = [
        'images.steamusercontent.com',
        'steamuserimages-a.akamaihd.net',
        'images.gamebanana.com',
    ];

    public static function register(ExternalApiRegistry $registry): void
    {
        $registry->register('gamebanana', 'https://gamebanana.com', null, [
            'rate' => ['limit' => 300, 'per' => 3600],
            'concurrency' => 2,
            'negative_ttl' => 86400,
        ]);
    }

    /**
     * @param string $mod the server's game (`servers.mod`)
     * @param string $map as the server reports it: `de_name` or `workshop/123/de_name`
     * @param bool $placeholder the game's placeholder when no picture is known (yet)
     */
    public static function url(string $mod, string $map, bool $placeholder = false): ?string
    {
        if (preg_match('/\A[a-z0-9_]{1,32}\z/i', $mod) !== 1) {
            return null;
        }

        $parsed =
            preg_match('~\A(?:workshop/(\d{1,20})/)?([a-z0-9_\-.]{1,64})\z~i', $map, $m) === 1
            && !str_contains($m[2], '..');

        if ($parsed) {
            [, $id, $name] = $m;
            foreach ([
                self::POOL . $mod . '/' . $name . '.webp',
                self::DIR . $mod . '/' . strtolower($name) . '.webp',
            ] as $file) {
                if (is_file(path('public/' . $file))) {
                    return (string) asset($file);
                }
            }

            $name = strtolower($name);
            if (GameCatalog::steamApp($mod) !== null || $id === '' && GameCatalog::gameBanana($mod) !== null) {
                self::queue($mod, $id, $name);
            }
        }

        $fallback = self::POOL . $mod . '/-.webp';

        return $placeholder && is_file(path('public/' . $fallback)) ? (string) asset($fallback) : null;
    }

    /**
     * The picture of the item titled as the map; a title holding the name as a whole word counts only for an item
     * that is a map (a Workshop sticker may be called "de_cache Stop Sign").
     *
     * @param list<array{title: string, url: string, map: bool}> $items
     * @param ?string $name null = the first item (it was asked for by its id)
     */
    public static function pick(array $items, ?string $name): ?string
    {
        $loose = null;
        foreach ($items as $item) {
            if ($item['url'] === '') {
                continue;
            }
            if ($name === null || strcasecmp(trim($item['title']), $name) === 0) {
                return $item['url'];
            }
            if (
                $loose === null
                && $item['map']
                && preg_match('~(?<![a-z0-9_])' . preg_quote($name, '~') . '(?![a-z0-9_])~i', $item['title']) === 1
            ) {
                $loose = $item['url'];
            }
        }

        return $loose;
    }

    private static function queue(string $mod, string $id, string $name): void
    {
        $key = 'map_picture.' . $mod . '.' . $name;
        if (cache()->has('map_picture.tried.' . $mod . '.' . $name)) {
            return;
        }

        try {
            $queue = app(QueueService::class);
            if ($queue->hasBackgroundConsumer()) {
                $queue->pushBackgroundOnce(FetchMapPicture::class, $key, [$key], static fn(): array => [
                    'mod' => $mod,
                    'id' => $id,
                    'name' => $name,
                ]);

                return;
            }
        } catch (Throwable $e) {
            logs()->warning('map_picture.enqueue_failed', ['error' => $e->getMessage()]);
        }

        SWRQueue::queue($key, static fn() => self::download($mod, $id, $name));
    }

    public static function download(string $mod, string $id, string $name): void
    {
        if (
            preg_match('/\A[a-z0-9_]{1,32}\z/i', $mod) !== 1
            || preg_match('/\A[a-z0-9_\-.]{1,64}\z/', $name) !== 1
            || $name === '.'
            || str_contains($name, '..')
            || $id !== '' && preg_match('/\A[0-9]{1,20}\z/', $id) !== 1
        ) {
            return;
        }

        $lock = Locks::acquire('map_picture.' . $mod . '.' . $name . '.download', FetchMapPicture::TIMEOUT);
        if ($lock === null) {
            return;
        }

        try {
            if (!is_file(path('public/' . self::DIR . $mod . '/' . $name . '.webp'))) {
                self::fetch($mod, $id, $name);
            }
        } finally {
            $lock->release();
        }
    }

    private static function fetch(string $mod, string $id, string $name): void
    {
        $tried = 'map_picture.tried.' . $mod . '.' . $name;
        if (cache()->has($tried)) {
            return;
        }

        $app = GameCatalog::steamApp($mod);
        $game = GameCatalog::gameBanana($mod);
        $answers = [];
        $urls = [];

        if ($app !== null) {
            [$urls[], $answers[]] = self::workshop($app, $id, $name);
        }
        // A map named by its Workshop id is that item: another site's map of the same name may be a different one.
        if ($id === '' && $game !== null) {
            [$urls[], $answers[]] = self::gameBanana($game, $name);
        }

        // A source that did not answer is asked again on the next view; an answer without a picture waits an hour.
        if (!in_array(true, $answers, true)) {
            return;
        }
        cache()->set($tried, 1, self::RETRY);

        foreach (array_filter($urls) as $url) {
            if (
                parse_url($url, PHP_URL_SCHEME) === 'https'
                && in_array(parse_url($url, PHP_URL_HOST), self::HOSTS, true)
                && self::store($url, path('public/' . self::DIR . $mod . '/' . $name . '.webp'))
            ) {
                return;
            }
        }
    }

    /** @return array{?string, bool} picture, whether Steam answered */
    private static function workshop(string $app, string $id, string $name): array
    {
        $api = app(ExternalApi::class);
        $result = $id !== ''
            ? $api->get(
                'steam',
                'IPublishedFileService/GetDetails/v1/',
                ['publishedfileids' => [$id], 'includeadditionalpreviews' => 1],
                self::TTL,
            )
            : $api->get(
                'steam',
                'IPublishedFileService/QueryFiles/v1/',
                [
                    'appid' => $app,
                    'search_text' => $name,
                    'query_type' => 12,
                    'numperpage' => 20,
                    'return_details' => 1,
                    'return_tags' => 1,
                    'return_previews' => 1,
                ],
                self::TTL,
            );

        $items = [];
        foreach ((array) ( $result->data['response']['publishedfiledetails'] ?? [] ) as $file) {
            $tags = array_column((array) ( $file['tags'] ?? [] ), 'tag');
            // The cover is a 555 px thumbnail; the author's first screenshot is full size.
            $shots = array_filter(
                (array) ( $file['previews'] ?? [] ),
                static fn($p): bool => (
                    is_array($p)
                    && (int) ( $p['preview_type'] ?? -1 ) === 0
                    && is_string($p['url'] ?? null)
                ),
            );
            $items[] = [
                'title' => (string) ( $file['title'] ?? '' ),
                'url' => (string) ( reset($shots)['url'] ?? $file['preview_url'] ?? '' ),
                'map' => preg_grep('/map|campaign/i', array_map(strval(...), $tags)) !== [],
            ];
        }

        return [self::pick($items, $id !== '' ? null : $name), $result->data !== null || $result->reason === null];
    }

    /** @return array{?string, bool} picture, whether GameBanana answered */
    private static function gameBanana(int $game, string $name): array
    {
        $result = app(ExternalApi::class)->get(
            'gamebanana',
            'apiv11/Util/Search/Results',
            ['_sModelName' => 'Mod', '_sOrder' => 'best_match', '_idGameRow' => $game, '_sSearchString' => $name],
            self::TTL,
        );

        $items = [];
        foreach ((array) ( $result->data['_aRecords'] ?? [] ) as $record) {
            $images = array_filter((array) ( $record['_aPreviewMedia']['_aImages'] ?? [] ), is_array(...));
            // An 800 px copy exists only for a screenshot at least that wide.
            $image = current(array_filter($images, static fn(array $i): bool => isset($i['_sFile800']))) ?: reset(
                $images,
            );
            if (
                ( $record['_aRootCategory']['_sName'] ?? '' ) !== 'Maps'
                || (int) ( $record['_aGame']['_idRow'] ?? 0 ) !== $game
                || !is_array($image)
            ) {
                continue;
            }
            $items[] = [
                'title' => (string) ( $record['_sName'] ?? '' ),
                'url' => rtrim((string) ( $image['_sBaseUrl'] ?? '' ), '/') . '/' . (string) ( $image['_sFile'] ?? '' ),
                'map' => true,
            ];
        }

        return [self::pick($items, $name), $result->data !== null || $result->reason === null];
    }

    /** False when the picture is too small to look sharp as a cover, or could not be had. */
    private static function store(string $url, string $to): bool
    {
        if (!function_exists('imagewebp') || !function_exists('imagecreatefromstring')) {
            return false;
        }

        $part = $to . '.part';

        try {
            $bytes = (string) OutboundHttp::client('map_pictures', ['timeout' => 10.0])->get($url)->getBody();
            if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
                return false;
            }

            @mkdir(dirname($to), 0o775, true);
            file_put_contents($part, $bytes);
            $image = ImagePixels::fits($part) ? @imagecreatefromstring($bytes) : false;
            if ($image === false || imagesx($image) < self::MIN_WIDTH) {
                return false;
            }

            imagepalettetotruecolor($image);
            if (imagesx($image) > self::WIDTH) {
                $image = imagescale($image, self::WIDTH) ?: $image;
            }

            return imagewebp($image, $part, 82) && filesize($part) > 0 && rename($part, $to);
        } catch (Throwable $e) {
            logs()->warning('Map picture download failed: ' . $e->getMessage(), ['url' => $url]);

            return false;
        } finally {
            @unlink($part);
        }
    }
}
