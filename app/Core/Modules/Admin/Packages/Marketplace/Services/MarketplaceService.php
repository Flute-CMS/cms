<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Marketplace\Services;

use Exception;
use Flute\Core\Platform\Exceptions\PlatformException;
use GuzzleHttp\Exception\ConnectException;

class MarketplaceService
{
    /** Set when the platform failed: the next page loads answer from cache at once instead of waiting on it again. */
    private const DOWN_KEY = 'marketplace_api_down';

    private const DOWN_SECONDS = 30;

    private const PAGE_RETRY_SECONDS = 120;

    protected int $cacheTime = 3600;

    private PlatformCatalogSource $platform;

    public function __construct(?PlatformCatalogSource $platform = null)
    {
        $this->platform = $platform ?? app(PlatformCatalogSource::class);
    }

    /** @return array<array-key, mixed> empty for a site that is not connected */
    public function getModules(bool $force = false): array
    {
        if (!$this->platform->active()) {
            return [];
        }

        // The platform list is short and unfiltered; the screens search and group it in memory.
        $cacheKey = 'marketplace_modules_platform_' . app()->getLang();
        $fetch = fn(): array => $this->fetchOrFallback($cacheKey, fn() => $this->platform->rows('module'));

        return $force ? $fetch() : cache()->callback($cacheKey, $fetch, $this->cacheTime);
    }

    /** @return array<string, mixed> */
    public function getModuleBySlug(string $slug): array
    {
        return PlatformCatalogSource::find($this->getModules(), $slug);
    }

    /** @return list<array{version: string, date: string}> */
    public function getModuleVersions(string $slug): array
    {
        return PlatformCatalogSource::versions($this->getModuleBySlug($slug));
    }

    /**
     * The product's catalogue page as the platform sent it, [] when it has none or does not answer. A failure is
     * remembered briefly and never marks the whole marketplace down: the page only loses its extra blocks.
     *
     * @return array<array-key, mixed>
     */
    public function getModulePage(string $slug): array
    {
        if (!$this->platform->active()) {
            return [];
        }

        $cacheKey = 'marketplace_module_page_' . $slug;
        $cached = cache()->get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $this->updateModuleCacheKeys($cacheKey);
        if (cache()->get(self::DOWN_KEY) === true) {
            return [];
        }

        try {
            $page = $this->platform->page($slug);
            cache()->set($cacheKey, $page, $this->cacheTime);

            return $page;
        } catch (\Throwable $e) {
            logs()->warning('Marketplace page fetch failed: ' . $e->getMessage(), ['slug' => $slug]);
            $missing = $e instanceof PlatformException && $e->httpStatus() === 404;
            cache()->set($cacheKey, [], $missing ? $this->cacheTime : self::PAGE_RETRY_SECONDS);

            return [];
        }
    }

    /** @return list<array<string, mixed>> empty for a site that is not connected */
    public function getThemes(bool $force = false): array
    {
        if (!$this->platform->active()) {
            return [];
        }

        $cacheKey = 'marketplace_themes_platform_' . app()->getLang();
        $cached = $force ? null : cache()->get($cacheKey);
        if (is_array($cached)) {
            return array_values(array_filter($cached, 'is_array'));
        }

        $themes = $this->fetchOrFallback($cacheKey, fn() => $this->platform->rows('theme'));
        $themes = array_values(array_filter($themes, 'is_array'));
        cache()->set($cacheKey, $themes, $this->cacheTime);

        return $themes;
    }

    public function clearCache(): void
    {
        $cacheKeys = cache()->get('marketplace_module_caches', []);
        foreach (is_array($cacheKeys) ? $cacheKeys : [] as $key) {
            if (is_string($key)) {
                cache()->delete($key);
            }
        }

        cache()->delete('marketplace_module_caches');
    }

    protected function updateModuleCacheKeys(string $cacheKey): void
    {
        $cacheKeys = cache()->get('marketplace_module_caches', []);
        $cacheKeys = is_array($cacheKeys) ? $cacheKeys : [];
        if (!in_array($cacheKey, $cacheKeys, true)) {
            $cacheKeys[] = $cacheKey;
        }

        // Rewritten on every miss: the list must outlive every key it names.
        cache()->set('marketplace_module_caches', $cacheKeys, $this->cacheTime * 2);
    }

    /** The caller's cache()->callback() stores the fallback too, so every key is tracked for clearCache(). */
    private function fetchOrFallback(string $cacheKey, callable $callback, array $default = []): array
    {
        $this->updateModuleCacheKeys($cacheKey);

        try {
            if (cache()->get(self::DOWN_KEY) === true) {
                throw new Exception('Marketplace API marked unavailable');
            }
            $result = $callback();
            cache()->set($cacheKey, $result, $this->cacheTime);

            return is_array($result) ? $result : $default;
        } catch (\Throwable $e) {
            logs()->warning('Marketplace API error: ' . $e->getMessage(), ['cache_key' => $cacheKey]);
            // Only an unreachable API trips it, not a 404 for one module.
            if (
                $e instanceof ConnectException
                || $e instanceof PlatformException && $e->httpStatus() >= 500
                || preg_match('~cURL error~', $e->getMessage()) === 1
            ) {
                cache()->set(self::DOWN_KEY, true, self::DOWN_SECONDS);
            }

            $cached = cache()->get($cacheKey);
            if (is_array($cached)) {
                return $cached;
            }

            return $default;
        }
    }
}
