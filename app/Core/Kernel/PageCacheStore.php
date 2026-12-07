<?php

declare(strict_types = 1);

/**
 * @author Flames <flamesworkk@gmail.com>
 *
 * @copyright 2026 Flute
 */

namespace Flute\Core\Kernel;

use Flute\Core\Cache\CacheKeys;
use Flute\Core\Cache\SWRQueue;
use Flute\Core\Delivery\DeliveryPolicy;
use Flute\Core\Enums\BootContext;
use Flute\Core\Http\CspNonce;
use Flute\Core\Listeners\RedirectsListener;
use Flute\Core\Queue\Jobs\RefreshPageCache;
use Flute\Core\Router\Middlewares\BanCheckMiddleware;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Theme\ThemePreview;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class PageCacheStore
{
    public const TTL = 30;

    private const REFRESH_AHEAD = 5;

    private const TRACKING = '/^(utm_\w+|fbclid|gclid|dclid|gbraid|wbraid|msclkid|yclid|ysclid|igshid|mc_cid|mc_eid|_ga|_gl)$/i';

    public function getKey(FluteRequest $request): ?string
    {
        return is_performance() ? $this->buildKey($request) : null;
    }

    public function buildKey(FluteRequest $request, ?string $generation = null): ?string
    {
        $frontKey = $this->buildFrontKey($request, $generation);

        return $frontKey === null ? null : 'page_cache.' . app()->getLang() . '.' . md5($frontKey);
    }

    /** @return array{0: string, 1: string}|null address with its sorted query, response variant */
    private function variantOf(FluteRequest $request): ?array
    {
        if ($request->getMethod() !== 'GET') {
            return null;
        }

        $uri = $request->getPathInfo();

        if (BootContext::fromPath($uri) !== BootContext::Front || str_starts_with($uri, '/live')) {
            return null;
        }

        // A payment page or a payer's return is one person's money, and a return may be a gateway notification.
        if (preg_match('#^/(payment|lk|ik)/#', $uri) === 1) {
            return null;
        }

        if (
            $request->hasAuthenticationCookie()
            || $request->headers->has('Authorization')
            || $request->headers->has(ThemePreview::CHECK_HEADER)
        ) {
            return null;
        }

        // A demonstration site renders each visitor's own theme pick: no copy is shared.
        if (config('app.demo') === true) {
            return null;
        }

        $query = self::untracked($request);
        ksort($query);
        $variant = 'full';
        if ($request->htmx()->isHtmxRequest()) {
            if ($request->isPrefetch()) {
                return null;
            }

            $target = (string) $request->htmx()->getTarget();
            $target = preg_replace('/[^A-Za-z0-9_.:-]/', '', $target) ?: 'default';
            $variant = 'htmx.' . ( $request->htmx()->isBoosted() ? 'boosted' : 'fragment' ) . '.' . $target;
        }

        return [$uri . ( $query ? '?' . http_build_query($query) : '' ), $variant];
    }

    /** Key of the copy served before boot: built from the request alone, with every input the language is chosen from. */
    public function frontKey(FluteRequest $request): ?string
    {
        return is_performance() ? $this->buildFrontKey($request) : null;
    }

    public function buildFrontKey(FluteRequest $request, ?string $generation = null): ?string
    {
        $variant = $this->variantOf($request);

        if ($variant === null) {
            return null;
        }

        return hash('sha256', implode("\n", [
            $generation ?? self::generation(),
            $request->getSchemeAndHttpHost(),
            $request->getBaseUrl(),
            (string) config('app.default_theme'),
            $variant[0],
            $variant[1],
            $this->deviceSegment($request),
            $this->themeSegment($request),
            (string) $request->cookies->get('current_lang', ''),
            (string) $request->getPreferredLanguage((array) config('lang.available')),
            (string) config('lang.locale'),
            implode(',', (array) config('lang.available')),
        ]));
    }

    /** @return array<array-key, mixed> */
    public static function untracked(FluteRequest $request): array
    {
        return array_filter(
            $request->query->all(),
            static fn(string|int $name): bool => preg_match(self::TRACKING, (string) $name) !== 1,
            ARRAY_FILTER_USE_KEY,
        );
    }

    public function shouldStore(FluteRequest $request, Response $response): bool
    {
        // An htmx answer is revalidated by its ETag in the browser; the shared copy stays full pages only.
        if (
            $response->getStatusCode() !== 200
            || $request->htmx()->isHtmxRequest()
            || $response->headers->has('Set-Cookie')
            || session_status() === PHP_SESSION_ACTIVE
        ) {
            return false;
        }

        // @mago-expect analysis:non-existent-method — ResponseHeaderBag::get() is inherited from HeaderBag (vendor)
        if (str_contains((string) $response->headers->get('Cache-Control'), 'no-store')) {
            return false;
        }

        $content = $response->getContent();

        return (
            $content !== false
            && strlen($content) >= 100
            && strlen($content) <= ( 1024 * 1024 )
            && !$this->hasRedirectRule($request)
        );
    }

    /**
     * Rules fire after routing, a stored copy is served before it: an address with a rule is never stored.
     * Rules that cannot be read cannot fire either, so the page is stored as rendered.
     */
    private function hasRedirectRule(FluteRequest $request): bool
    {
        try {
            return RedirectsListener::hasRuleFor($request);
        } catch (Throwable) {
            return false;
        }
    }

    private function deviceSegment(FluteRequest $request): string
    {
        $userAgent = (string) $request->headers->get('User-Agent', '');

        if (preg_match('/Mobile|Android.*Mobile|iPhone|iPod/i', $userAgent)) {
            return 'mobile';
        }

        return preg_match('/iPad|Android|Tablet/i', $userAgent) ? 'tablet' : 'desktop';
    }

    /** Light or dark is rendered from the `theme` cookie (app.change_theme); charset-limited so it cannot mint keys. */
    private function themeSegment(FluteRequest $request): string
    {
        if (!config('app.change_theme', true)) {
            return 'default';
        }

        $mode = $request->cookies->get('theme');

        return is_string($mode) && preg_match('/^[a-z]{1,16}$/', $mode) === 1 ? $mode : 'default';
    }

    public function tryServe(FluteRequest $request): ?Response
    {
        if (RefreshPageCache::isRendering()) {
            return null;
        }

        $key = $this->getKey($request);
        if ($key === null) {
            return null;
        }

        try {
            $cached = cache()->get($key);
        } catch (Throwable) {
            return null;
        }

        if (!is_array($cached) || empty($cached['body'])) {
            $frontKey = $this->frontKey($request);

            return $frontKey === null ? null : $this->readFront($frontKey, $request, revalidate: true);
        }

        if (!$this->canServe($cached, $request, booted: true)) {
            return null;
        }

        $expires = $cached['expires'] ?? null;
        if (!empty($cached['warmed']) && is_int($expires) && $expires <= ( time() + self::REFRESH_AHEAD )) {
            $frontKey = $this->frontKey($request);
            if ($frontKey !== null) {
                RefreshPageCache::schedule($frontKey, $expires, $request);
            }
        }

        $response = $this->respond($cached);
        if ($response->isNotModified($request)) {
            CspNonce::keepStoredPolicy($response);
        }

        return $response;
    }

    public function tryServeFront(FluteRequest $request): ?Response
    {
        if (RefreshPageCache::isRendering()) {
            return null;
        }

        try {
            $key = $this->frontKey($request);
        } catch (Throwable) {
            return null;
        }

        return $key === null ? null : $this->readFront($key, $request);
    }

    public function readFront(string $key, FluteRequest $request, bool $revalidate = false): ?Response
    {
        $cached = PageCacheFiles::read($key);

        if (empty($cached['body']) || !is_int($cached['expires'] ?? null)) {
            return null;
        }

        if (!$this->canServe($cached, $request, booted: $revalidate)) {
            return null;
        }

        $expires = $cached['expires'];
        if ($expires <= time() && ( !$revalidate || !RefreshPageCache::schedule($key, $expires, $request) )) {
            return null;
        }

        $response = $this->respond($cached);

        if ($response->isNotModified($request)) {
            CspNonce::keepStoredPolicy($response);

            return $response;
        }

        // Compressed once when stored, not on every hit; a better encoding (or the server's own) is left to ResponseCompressor.
        if (
            is_string($cached['gzip'] ?? null)
            && !$response->headers->has('Content-Encoding')
            && DeliveryPolicy::encoding(
                (string) $request->headers->get('Accept-Encoding', ''),
                $request->headers->get(DeliveryPolicy::PROBE_HEADER),
            ) === 'gzip'
        ) {
            $response->setContent($cached['gzip']);
            $response->headers->set('Content-Encoding', 'gzip');
            $response->headers->remove('Content-Length');
            $response->setVary(['Accept-Encoding'], false);
        }

        return $response;
    }

    /** @param array<string, mixed> $cached */
    private function canServe(array $cached, FluteRequest $request, bool $booted): bool
    {
        if (config('app.maintenance_mode')) {
            return false;
        }

        // Sent before the ban middleware runs: the address is checked here.
        $ip = $request->getClientIp();
        $admitted = $booted
            ? app(BanCheckMiddleware::class)->addressBlockReason($ip) === null
            : BlockedAddresses::admits($ip);
        if (!$admitted || ( $cached['warmed'] ?? false ) !== true) {
            return $admitted;
        }

        return $booted && !$request->expectsJson() && !$request->isAjax() && array_diff_key($request->cookies->all(), [
            'theme' => true,
            'current_lang' => true,
        ]) === [];
    }

    /** @param array<string, mixed> $cached */
    private function respond(array $cached): Response
    {
        $response = new Response($cached['body'], $cached['status'] ?? 200);

        foreach ($cached['headers'] ?? [] as $name => $values) {
            if ($name === 'cache-control') {
                continue;
            }
            $response->headers->set($name, $values);
        }

        $response->setCache([
            'private' => true,
            'no_cache' => true,
            'must_revalidate' => true,
        ]);
        $response->headers->set('X-Page-Cache', 'HIT');
        $response->setVary(['HX-Request', 'HX-Boosted', 'HX-Preloaded', 'X-Flute-Prefetch'], false);

        return $response;
    }

    /**
     * Drops both copies. Call it wherever what anonymous visitors see has changed.
     *
     * @param ?\Flute\Core\Cache\Contracts\CacheInterface $cache the caller's own cache, when it holds one
     */
    public static function flush(?object $cache = null): void
    {
        try {
            ( $cache ?? cache() )->deleteByTag(CacheKeys::PAGE_CACHE_TAG);
        } finally {
            self::forgetFront();
        }
    }

    public static function generation(): string
    {
        return PageCacheFiles::generation();
    }

    public static function forgetFront(): void
    {
        PageCacheFiles::clear();
    }

    public function store(FluteRequest $request, Response $response, ?string $generation = null): void
    {
        if (!is_performance()) {
            return;
        }

        BlockedAddresses::refreshLater();
        $generation ??= self::generation();
        $key = $this->buildKey($request, $generation);
        // A tagged address is served the plain copy but never becomes it: its links may carry the tags on.
        if (
            $key === null
            || count(self::untracked($request)) !== count($request->query->all())
            || !$this->shouldStore($request, $response)
        ) {
            return;
        }

        $content = $response->getContent(); // @mago-expect analysis:non-existent-method — Symfony Response::getContent is real; analyzer false positive
        if ($content === false) {
            return;
        }

        $excluded = ['set-cookie', 'x-debug-token', 'x-debug-token-link', 'cache-control'];
        $headers = array_diff_key($response->headers->all(), array_flip($excluded));
        $entry = ['body' => $content, 'status' => 200, 'headers' => $headers];
        if (RefreshPageCache::needsGuestChecks()) {
            if (!str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
                return;
            }

            $entry['warmed'] = true;
        }
        $frontKey = $this->buildFrontKey($request, $generation);

        SWRQueue::queue('page_cache_store.' . $key, static function () use (
            $key,
            $frontKey,
            $entry,
            $content,
            $generation,
        ): void {
            if ($generation !== self::generation() || !RefreshPageCache::canStore($frontKey)) {
                return;
            }

            $entry['expires'] = time() + self::TTL;
            cache()->set($key, $entry, self::TTL, [CacheKeys::PAGE_CACHE_TAG]);
            if ($frontKey !== null) {
                $gzip = function_exists('gzencode') && strlen($content) >= 1024 ? gzencode($content, 6) : false;
                self::writeFront($frontKey, $entry + ['gzip' => $gzip ?: null]);
            }
        });
    }

    public static function frontExpires(string $key): ?int
    {
        $expires = PageCacheFiles::read($key)['expires'] ?? null;

        return is_int($expires) ? $expires : null;
    }

    /** @param array<string, mixed> $entry */
    public static function writeFront(string $key, array $entry): void
    {
        PageCacheFiles::write($key, $entry);
    }
}
