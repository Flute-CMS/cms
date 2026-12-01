<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Translation\Services;

use Flute\Core\Localization\CommunityPhraseGuard;
use Flute\Core\Localization\CommunityTranslations;
use Flute\Core\Localization\Languages;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Theme\ThemeManager;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Utils;
use Throwable;

/**
 * Downloads the community catalogue (platform v2) and writes the community layer per site language.
 * A string is applied only when its source hash matches the site's own English text and its markup is valid.
 */
final class CommunityTranslationSync
{
    /** Response body above this is ignored, so a huge catalogue cannot exhaust memory. */
    public const MAX_BYTES = 8 * 1024 * 1024;

    public const CORE_PRODUCT = 'flute-core';

    public function __construct(
        private readonly Client $http,
        private readonly CommunityTranslations $store,
        private ?string $baseUrl = null,
    ) {
    }

    public function enabled(): bool
    {
        return (bool) config('lang.community_sync', true);
    }

    public function lastSyncAt(): ?int
    {
        $at = $this->readState()['last_sync_at'] ?? null;

        return is_int($at) ? $at : null;
    }

    /**
     * Builds the inputs from the app and runs the sync; the command, the scheduler and the admin action share it.
     *
     * @return array{ok: bool, locales: int, strings: int, reason: ?string}
     */
    public function run(): array
    {
        if (!$this->enabled()) {
            return ['ok' => false, 'locales' => 0, 'strings' => 0, 'reason' => 'disabled'];
        }

        return $this->sync($this->products(), $this->locales(), self::englishByProduct($this->catalogueFiles()));
    }

    /**
     * @param list<string> $products
     * @param list<string> $locales
     * @param array<string, array<string, string>> $englishByProduct product => ["domain.key" => English text]
     * @return array{ok: bool, locales: int, strings: int, reason: ?string}
     */
    public function sync(array $products, array $locales, array $englishByProduct): array
    {
        $state = $this->readState();
        $merged = [];

        foreach ($locales as $locale) {
            $texts = [];

            foreach ($products as $product) {
                $key = $product . '/' . $locale;
                [$status, $contribution, $etag] = $this->fetch(
                    $product,
                    $locale,
                    $englishByProduct[$product] ?? [],
                    isset($state['etags'][$key]) && is_string($state['etags'][$key]) ? $state['etags'][$key] : null,
                );

                if ($status === 'error') {
                    $this->warn('Community translations sync failed; the previous files are kept.');

                    return ['ok' => false, 'locales' => 0, 'strings' => 0, 'reason' => 'failed'];
                }

                if ($status === 'ok') {
                    $state['products'][$key] = $contribution;
                    if ($etag !== null) {
                        $state['etags'][$key] = $etag;
                    }
                    $texts = array_replace($texts, $contribution);
                } else {
                    $stored = $state['products'][$key] ?? [];
                    $texts = array_replace($texts, is_array($stored) ? $stored : []);
                }
            }

            $merged[$locale] = $texts;
        }

        $this->store->write($merged);
        $state['last_sync_at'] = time();
        $this->writeState($state);

        $strings = 0;
        foreach ($merged as $texts) {
            $strings += count($texts);
        }

        return ['ok' => true, 'locales' => count($merged), 'strings' => $strings, 'reason' => null];
    }

    /**
     * @param list<array{path: string, locale: string, domain: string}> $files
     * @return array<string, array<string, string>>
     */
    public static function englishByProduct(array $files): array
    {
        $out = [];

        foreach ($files as $file) {
            if ($file['locale'] !== 'en' || !is_file($file['path'])) {
                continue;
            }

            $data = include $file['path'];

            if (!is_array($data)) {
                continue;
            }

            $product = self::productOf($file['path']);

            foreach (self::flatten($data) as $key => $text) {
                $out[$product][$file['domain'] . '.' . $key] = $text;
            }
        }

        return $out;
    }

    /**
     * @return array{0: string, 1: array<string, string>, 2: ?string} status (ok|unchanged|error), texts, ETag
     */
    private function fetch(string $product, string $locale, array $english, ?string $etag): array
    {
        $url =
            $this->baseUrl()
            . '/v2/localize/catalogue/'
            . rawurlencode($product)
            . '/'
            . rawurlencode($locale)
            . '?format=2';
        $headers = $etag !== null && $etag !== '' ? ['If-None-Match' => $etag] : [];

        try {
            $response = $this->http->request('GET', $url, ['headers' => $headers, 'stream' => true]);
        } catch (Throwable $e) {
            $this->warn('Community catalogue fetch failed for ' . $product . '/' . $locale . ': ' . $e->getMessage());

            return ['error', [], null];
        }

        $status = $response->getStatusCode();

        if ($status === 304 || $status === 404) {
            return ['unchanged', [], null];
        }

        if ($status < 200 || $status >= 300) {
            $this->warn('Community catalogue fetch failed for ' . $product . '/' . $locale . ': HTTP ' . $status);

            return ['error', [], null];
        }

        if ((int) $response->getHeaderLine('Content-Length') > self::MAX_BYTES) {
            $this->warn('Community catalogue for ' . $product . '/' . $locale . ' is too large.');

            return ['error', [], null];
        }

        $body = Utils::copyToString($response->getBody(), self::MAX_BYTES + 1);

        if (strlen($body) > self::MAX_BYTES) {
            $this->warn('Community catalogue for ' . $product . '/' . $locale . ' is too large.');

            return ['error', [], null];
        }

        $data = json_decode($body, true);

        if (!is_array($data) || (int) ( $data['format'] ?? 0 ) !== 2 || !is_array($data['strings'] ?? null)) {
            $this->warn('Community catalogue for ' . $product . '/' . $locale . ' is malformed.');

            return ['error', [], null];
        }

        $etagHeader = $response->getHeaderLine('ETag');

        return ['ok', $this->match($data['strings'], $english), $etagHeader !== '' ? $etagHeader : null];
    }

    /** @param array<array-key, mixed> $strings @param array<string, string> $english @return array<string, string> */
    private function match(array $strings, array $english): array
    {
        $out = [];

        foreach ($strings as $domain => $keys) {
            if (!is_string($domain) || !is_array($keys)) {
                continue;
            }

            foreach ($keys as $key => $entries) {
                if (!is_string($key) || !is_array($entries)) {
                    continue;
                }

                $id = $domain . '.' . $key;
                $source = $english[$id] ?? null;

                if (!is_string($source) || $source === '') {
                    continue;
                }

                $hash = substr(hash('sha256', $source), 0, 16);

                foreach ($entries as $entry) {
                    if (!is_array($entry) || !is_string($entry['h'] ?? null) || !hash_equals($hash, $entry['h'])) {
                        continue;
                    }

                    $text = $entry['t'] ?? null;

                    if (!is_string($text) || $text === '' || !CommunityPhraseGuard::valid($source, $text)) {
                        continue;
                    }

                    $out[$id] = $text;

                    break;
                }
            }
        }

        return $out;
    }

    private function baseUrl(): string
    {
        return $this->baseUrl ??= rtrim((string) config('platform.api_base_url', 'https://api.flute-cms.com'), '/');
    }

    /** @return list<string> */
    private function products(): array
    {
        $products = [self::CORE_PRODUCT];

        foreach (app(ModuleManager::class)->getActive() as $module) {
            $slug = strtolower((string) $module->key);

            if ($slug !== '') {
                $products[] = $slug;
            }
        }

        $theme = app(ThemeManager::class)->getCurrentTheme();

        if ($theme !== '') {
            $products[] = $theme;
        }

        return $products;
    }

    /** @return list<string> */
    private function locales(): array
    {
        return array_values(array_diff(Languages::editable(), ['en']));
    }

    /** @return list<array{path: string, locale: string, domain: string}> */
    private function catalogueFiles(): array
    {
        return app(TranslationService::class)->catalogueFiles();
    }

    private static function productOf(string $path): string
    {
        $path = str_replace('\\', '/', $path);

        if (preg_match('~/app/Modules/([^/]+)/~', $path, $m) === 1) {
            return strtolower($m[1]);
        }

        if (preg_match('~/app/Themes/([^/]+)/~', $path, $m) === 1) {
            return strtolower($m[1]);
        }

        return self::CORE_PRODUCT;
    }

    /** @param array<array-key, mixed> $data @return array<string, string> */
    private static function flatten(array $data, string $prefix = ''): array
    {
        $out = [];

        foreach ($data as $key => $value) {
            $key = $prefix . $key;

            if (is_array($value)) {
                $out += self::flatten($value, $key . '.');
            } elseif (is_string($value) && trim($value) !== '') {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    private function stateFile(): string
    {
        return $this->store->directory() . '/.state.json';
    }

    /** @return array{etags: array<string, string>, products: array<string, array<string, string>>, last_sync_at: ?int} */
    private function readState(): array
    {
        $file = $this->stateFile();
        $data = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;
        $data = is_array($data) ? $data : [];

        return [
            'etags' => is_array($data['etags'] ?? null) ? $data['etags'] : [],
            'products' => is_array($data['products'] ?? null) ? $data['products'] : [],
            'last_sync_at' => is_int($data['last_sync_at'] ?? null) ? $data['last_sync_at'] : null,
        ];
    }

    /** @param array{etags: array<string, string>, products: array<string, array<string, string>>, last_sync_at: ?int} $state */
    private function writeState(array $state): void
    {
        $dir = dirname($this->stateFile());

        if (!is_dir($dir) && !@mkdir($dir, 0o775, true) && !is_dir($dir)) {
            return;
        }

        @file_put_contents($this->stateFile(), (string) json_encode($state), LOCK_EX);
    }

    private function warn(string $message): void
    {
        // Bare unit tests have no logs helper.
        if (!function_exists('logs')) {
            return;
        }

        logs('platform')->warning($message);
    }
}
