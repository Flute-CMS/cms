<?php

declare(strict_types = 1);

namespace Flute\Core\Listeners;

use Flute\Core\Database\DatabaseTimingLogger;
use Flute\Core\Delivery\DeliveryPolicy;
use Flute\Core\Delivery\DeliveryState;
use Flute\Core\Delivery\EarlyHints;
use Flute\Core\Delivery\ServerEnvironment;
use Flute\Core\Events\ResponseEvent;
use Flute\Core\Http\CspNonce;
use Flute\Core\Modules\Page\Services\WidgetRenderTiming;
use Flute\Core\Router\RoutingTiming;
use Flute\Core\Services\SessionService;
use Flute\Core\Template\TemplateAssets;
use Flute\Core\Template\TemplateRenderTiming;
use Symfony\Component\HttpFoundation\Response;

class HeadersListener
{
    private const ONE_SHOT_HEADERS = [
        'X-Toasts',
        'X-Wire-Events',
        'HX-Trigger',
        'HX-Trigger-After-Swap',
        'HX-Trigger-After-Settle',
        'HX-Location',
        'HX-Redirect',
        'HX-Refresh',
    ];

    public static function policy(string ...$formTargets): string
    {
        $sources = ["'self'"];

        foreach ($formTargets as $target) {
            $source = $target === 'https:' ? $target : self::source($target);
            if ($source !== null) {
                $sources[] = $source;
            }
        }

        return (
            "frame-ancestors 'self'; object-src 'none'; base-uri 'self'; form-action "
            . implode(' ', array_unique($sources))
            . ';'
        );
    }

    public static function onRouteResponse(ResponseEvent $event): void
    {
        $response = $event->getResponse();
        /** @var SessionService $session */
        $session = session();
        $sessionName = $session->getName();
        $hasSessionCookie = $sessionName !== '' && isset($_COOKIE[$sessionName]);
        // Reading a closed session re-opens its file and holds the lock for the whole response: an SSE stream would block the browser's other requests.
        $shouldUseSession = !$session->isClosed() && ( $session->isStarted() || $hasSessionCookie );
        $isLoggedIn = $shouldUseSession && $session->has('user_id');

        header_remove('X-Powered-By');

        $contentType = (string) $response->headers->get('Content-Type', '');
        $isHtml = str_contains($contentType, 'text/html') || !$response->headers->has('Content-Type');

        // A response with its own policy (a gateway's checkout page, a private file) keeps it; one that says nothing
        // about scripts (OAuth consent, a payment form) still gets the site's script policy.
        // Connecting to the platform ends in a redirect to its cabinet, often right after a form (re-auth).
        $policy = (string) (
            $response->headers->get('Content-Security-Policy') ?? self::policy((string) config(
                'platform.cabinet_url',
                '',
            ))
        );
        if ($isHtml && preg_match('/(^|;)\s*(script-src|default-src)\b/', $policy) !== 1) {
            if (CspNonce::enforced()) {
                $policy .= ' ' . CspNonce::scriptSrc();
            } else {
                // A report is a request of its own: one page in ten reports, the console shows them on all.
                $reportOnly = CspNonce::reportOnly();
                $response->headers->set(
                    'Content-Security-Policy-Report-Only',
                    is_debug() || random_int(1, 10) === 1
                        ? $reportOnly
                        : (string) preg_replace('/;\s*report-uri[^;]*/', '', $reportOnly),
                );
            }
        }
        $response->headers->set('Content-Security-Policy', $policy);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // `payment=(self)`: a gateway's widget in our own frame may delegate Apple / Google Pay to the
        // gateway; that frame's page sets its own policy, which is kept.
        if (!$response->headers->has('Permissions-Policy')) {
            $response->headers->set(
                'Permissions-Policy',
                'geolocation=(), microphone=(self), camera=(), payment=(self), usb=(), magnetometer=(), gyroscope=(), accelerometer=()',
            );
        }
        // An OAuth popup's return page drops it: arriving from the provider with it would cut the popup off its opener.
        if (!$response->headers->has('Cross-Origin-Opener-Policy')) {
            $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');
        }
        $response->headers->set('Cross-Origin-Resource-Policy', 'cross-origin');
        $response->headers->set('X-DNS-Prefetch-Control', 'on');

        // This host only: includeSubDomains would force HTTPS on every subdomain of the site (a plain-HTTP panel or
        // download mirror stops opening), and preload is a submission to the browsers' list, the owner's decision.
        if (request()->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        // A route marked `_noindex` gets it in the layout's meta; a fragment or partial of it has no layout.
        if (request()->attributes->get('_noindex') === true && !$response->headers->has('X-Robots-Tag')) {
            $response->headers->set('X-Robots-Tag', 'noindex, follow');
        }

        $appKey = (string) config('app.key');

        if ($shouldUseSession && !$session->has('auth_token') && $appKey !== '') {
            $userId = $isLoggedIn ? (string) $session->get('user_id', '0') : '0';
            $state = $isLoggedIn ? '1:' . $userId : '0:guest';
            $secret = $appKey;
            $seed = bin2hex(random_bytes(8));
            $token = hash_hmac('sha256', $state . '|' . $session->getId() . '|' . $seed, $secret);
            $session->set('auth_token', $token);
        }

        if (request()->getMethod() === 'HEAD') {
            $response->headers->set('Cache-Control', 'no-cache');
        }

        $justLoggedInAt = $shouldUseSession ? $session->get('just_logged_in_at') : null;
        $justLoggedInRecent = is_int($justLoggedInAt) && $justLoggedInAt > ( time() - 10 );

        if ($justLoggedInRecent) {
            $response->setCache([
                'no_cache' => true,
                'no_store' => true,
                'must_revalidate' => true,
                'private' => true,
            ]);
            $response->setExpires(new \DateTimeImmutable('@0'));
            $session->remove('just_logged_in_at');
        } elseif (
            $response->isRedirection()
            && !in_array((string) $response->headers->get('Cache-Control'), ['no-cache, private', 'no-cache'], true)
        ) {
            // A redirect that names how long it may be kept (a signed link to a file) is no page: its policy stays.
        } elseif ($isHtml || request()->htmx()->isHtmxRequest() || request()->htmx()->isBoosted() || is_development()) {
            // Kept by the browser but asked again every time: the ETag below turns an unchanged answer into a 304.
            // Never no-store here: it would also shut the back/forward cache.
            if (!str_contains((string) $response->headers->get('Cache-Control'), 'no-store')) {
                $response->setCache([
                    'no_cache' => true,
                    'must_revalidate' => true,
                    'private' => true,
                ]);
                $response->setExpires(new \DateTimeImmutable('@0'));
            }
        } elseif (
            is_performance()
            && request()->isMethodCacheable()
            && in_array((string) $response->headers->get('Cache-Control'), ['no-cache, private', 'no-cache'], true)
        ) {
            // Only what the controller left at the default: its own policy (a payment status, a private file) stays.
            // A bearer token, a session or any cookie of the visitor makes the answer personal: a shared cache must not keep it.
            $personal =
                $isLoggedIn
                || $shouldUseSession
                || request()->headers->has('Authorization')
                || $response->headers->has('Set-Cookie')
                || array_diff_key(request()->cookies->all(), ['theme' => true, 'current_lang' => true]) !== [];

            if ($response->getStatusCode() !== 200) {
                $response->headers->set('Cache-Control', 'no-cache, private');
            } elseif ($personal) {
                $response->setCache([
                    'private' => true,
                    'max_age' => 300,
                ]);
                $response->headers->addCacheControlDirective('stale-while-revalidate', '600');
            } else {
                $response->setCache([
                    'public' => true,
                    'max_age' => 900,
                    's_maxage' => 1800,
                ]);
                $response->headers->addCacheControlDirective('stale-while-revalidate', '86400');
                $response->setVary(['Cookie', 'Authorization', 'Accept-Language'], false);
            }
        }

        // The markup already varies by user, language and theme, so its hash is a safe ETag.
        $request = request();
        if (
            $response->getStatusCode() === 200
            && $request->isMethodCacheable()
            && !str_contains((string) $response->headers->get('Cache-Control'), 'no-store')
            && !self::carriesOneShotHeaders($response)
        ) {
            if (!$response->headers->has('ETag')) {
                $content = $response->getContent();
                if ($content !== false && strlen($content) < 512000) {
                    $response->setEtag(self::etagOf($content));
                }
            }
            if ($response->isNotModified($request)) {
                CspNonce::keepStoredPolicy($response);
            }
        }

        self::declareEarlyHints($response, $isHtml);

        // Vary: Cookie effectively disables CDN caching for anonymous users
        // (each session cookie = unique cache entry). Only add it for authenticated users.
        $varyHeaders = ['HX-Request', 'HX-Boosted', 'HX-Preloaded', 'X-Flute-Prefetch', CspNonce::HEADER];

        if ($isLoggedIn) {
            $varyHeaders[] = 'Cookie';
            $varyHeaders[] = 'Authorization';
        }

        $varyHeaders = array_unique(array_merge($response->getVary(), $varyHeaders));
        $response->setVary($varyHeaders, false);

        self::attachServerTimingHeader($response);
        self::dropPrefetchCookies($response);
    }

    /** FrankenPHP sends a 103 itself from the saved preloads; elsewhere a Link header lets a CDN turn it into one. */
    private static function declareEarlyHints(Response $response, bool $isHtml): void
    {
        $request = request();
        if (!$isHtml || $response->getStatusCode() !== 200 || !EarlyHints::isNavigation($request)) {
            return;
        }

        $mode = DeliveryPolicy::earlyHints(ServerEnvironment::detect($request->server->all()));
        $content = $mode === null ? false : $response->getContent();
        if (!is_string($content)) {
            return;
        }

        $hints = EarlyHints::fromHtml($content);

        if ($mode === DeliveryPolicy::HINTS_SEND) {
            DeliveryState::saveHints($hints);
        } elseif ($hints !== [] && !$response->headers->has('Link')) {
            $response->headers->set('Link', implode(', ', $hints));
        }
    }

    /**
     * A 304 makes the browser reuse its stored copy with the stored headers: a toast or a trigger
     * kept there would fire again, and one sent now would ride on a body the client never renders.
     */
    private static function carriesOneShotHeaders(Response $response): bool
    {
        foreach (self::ONE_SHOT_HEADERS as $header) {
            if ($response->headers->has($header)) {
                return true;
            }
        }

        return false;
    }

    /** A guest's stateless CSRF token changes every render: it is hashed out and a ten-minute slot hashed in (the token lives two hours). */
    private static function etagOf(string $content): string
    {
        // A fresh nonce changes every render; an echoed one is the page's own and must keep its copies apart.
        $nonce = CspNonce::echoed() === null ? CspNonce::used() : null;
        $content = $nonce === null ? $content : str_replace($nonce, '', $content);
        $stable = preg_replace('/stateless:\d+:[0-9a-f]+:[0-9a-f]+/', 'stateless', $content, -1, $tokens);
        // Kit fields and editors end their ids with a random number, menus with a counter a resident worker keeps across requests.
        $stable = preg_replace('/(field-(?:error|description)-[\w-]*)-\d+\b/', '$1', $stable ?? $content) ?? $stable;
        $stable =
            preg_replace(
                '/\b((?:menu|quick-actions|editor)-[0-9a-f]{8}|server-connect-\d+)-\d+\b/',
                '$1',
                $stable ?? $content,
            ) ?? $stable;

        return md5(( $tokens > 0 ? intdiv(time(), 600) . '|' : '' ) . ( $stable ?? $content ));
    }

    /** A prefetch can land after a login rotated the session; its fresh Set-Cookie would log the browser out. */
    private static function dropPrefetchCookies(Response $response): void
    {
        if (!request()->htmx()->isPrefetch()) {
            return;
        }

        header_remove('Set-Cookie');
        foreach ($response->headers->getCookies() as $cookie) {
            $response->headers->removeCookie($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
        }
    }

    private static function attachServerTimingHeader(Response $response): void
    {
        if (!is_debug()) {
            return;
        }

        $request = request();
        if ($request->isPrefetch()) {
            return;
        }

        $now = microtime(true);
        $start = defined('FLUTE_ROUTER_START') ? (float) constant('FLUTE_ROUTER_START') : $now;
        $appMs = max(0.0, ( $now - $start ) * 1000);

        $dbMs = DatabaseTimingLogger::getTotalTime() * 1000;
        $dbCount = DatabaseTimingLogger::getTotalCount();
        $viewTimes = TemplateRenderTiming::all();
        $viewMs = array_sum($viewTimes) * 1000;
        $viewCount = count($viewTimes);
        $widgetMs = WidgetRenderTiming::getTotalTime() * 1000;
        $widgetCount = WidgetRenderTiming::getTotalCount();
        $segments = RoutingTiming::all();

        $metrics = [
            self::serverTimingMetric('app', $appMs),
            self::serverTimingMetric('db', $dbMs, 'queries:' . $dbCount),
            self::serverTimingMetric('views', $viewMs, 'count:' . $viewCount),
            self::serverTimingMetric('widgets', $widgetMs, 'count:' . $widgetCount),
            self::serverTimingMetric('scss', TemplateAssets::getAssetsCompileTime() * 1000),
        ];

        // Emitted per segment, NOT summed: "Controller" is nested inside
        // "Middleware+Controller", so a total would double-count it and can exceed `app`.
        foreach ($segments as $segment => $seconds) {
            $metrics[] = self::serverTimingMetric(
                'route_' . strtolower((string) preg_replace('/[^a-z0-9]+/i', '_', (string) $segment)),
                $seconds * 1000,
            );
        }

        $response->headers->set('Server-Timing', implode(', ', $metrics));
        $response->headers->set('X-Flute-DB-Queries', (string) $dbCount);
        $response->headers->set('X-Flute-Views', (string) $viewCount);
        $response->headers->set('X-Flute-Widgets', (string) $widgetCount);
        $response->headers->set('X-Flute-Query-Summary', self::querySummaryHeader());
        $response->headers->set('X-Flute-Widget-Summary', self::widgetSummaryHeader());
    }

    private static function serverTimingMetric(string $name, float $durationMs, ?string $description = null): string
    {
        $metric = $name . ';dur=' . number_format(max(0.0, $durationMs), 2, '.', '');

        if ($description !== null) {
            $metric .= ';desc="' . str_replace(['"', '\\'], '', $description) . '"';
        }

        return $metric;
    }

    private static function querySummaryHeader(): string
    {
        $queries = DatabaseTimingLogger::getQueries();
        if (empty($queries)) {
            return '';
        }

        $groups = [];
        foreach ($queries as $query) {
            $statement = preg_replace('/\s+/', ' ', (string) ( $query['query'] ?? '' ));
            $statement = substr($statement, 0, 90);

            if (!isset($groups[$statement])) {
                $groups[$statement] = [
                    'count' => 0,
                    'time' => 0.0,
                ];
            }

            $groups[$statement]['count']++;
            $groups[$statement]['time'] += (float) ( $query['time'] ?? 0.0 );
        }

        uasort($groups, static fn($a, $b) => $b['count'] <=> $a['count']);

        $summary = [];
        foreach (array_slice($groups, 0, 5, true) as $statement => $group) {
            $summary[] = sprintf(
                '%dx %.1fms %s',
                $group['count'],
                $group['time'] * 1000,
                str_replace(['"', '\\', "\r", "\n"], '', $statement),
            );
        }

        return implode(' | ', $summary);
    }

    private static function widgetSummaryHeader(): string
    {
        $widgets = WidgetRenderTiming::all();
        if (empty($widgets)) {
            return '';
        }

        arsort($widgets);

        $counts = WidgetRenderTiming::counts();
        $summary = [];
        foreach (array_slice($widgets, 0, 5, true) as $widget => $seconds) {
            $summary[] = sprintf(
                '%s %dx %.1fms',
                str_replace(['"', '\\', "\r", "\n"], '', (string) $widget),
                $counts[$widget] ?? 1,
                $seconds * 1000,
            );
        }

        return implode(' | ', $summary);
    }

    private static function source(string $url): ?string
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $port = parse_url($url, PHP_URL_PORT);

        if (in_array($scheme, ['http', 'https'], true)) {
            return preg_match('/^(?:[a-z0-9-]+(?:\.[a-z0-9-]+)*|\[[0-9a-f:.]+\])$/', $host) === 1
                ? $scheme . '://' . $host . ( is_int($port) ? ':' . $port : '' )
                : null;
        }

        return preg_match('/^[a-z][a-z0-9+.-]*$/', $scheme) === 1
        && !in_array($scheme, ['javascript', 'data', 'vbscript', 'blob', 'file'], true)
            ? $scheme . ':'
            : null;
    }
}
