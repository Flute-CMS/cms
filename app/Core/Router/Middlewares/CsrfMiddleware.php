<?php

declare(strict_types = 1);

namespace Flute\Core\Router\Middlewares;

use Closure;
use Flute\Core\Services\CsrfTokenService;
use Flute\Core\Support\BaseMiddleware;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;

class CsrfMiddleware extends BaseMiddleware
{
    protected CsrfTokenService $csrfTokenService;

    public function __construct(CsrfTokenService $csrfTokenService)
    {
        $this->csrfTokenService = $csrfTokenService;
    }

    public function handle(FluteRequest $request, Closure $next, mixed ...$args): Response
    {
        if (!$this->isInstalled()) {
            return $next($request);
        }

        if ($this->shouldValidateToken($request) && $this->isCrossSite($request)) {
            return $this->error()->forbidden(\__('def.csrf_expired'));
        }

        if ($this->shouldValidateToken($request) && !$this->isTokenValid($request)) {
            $message = \__('def.csrf_expired');
            $response = $this->error()->forbidden($message);

            if ($this->isAsyncRequest($request)) {
                $this->csrfTokenService->refreshToken();

                // Strip the HTML error page: htmx head-support would merge its <head> and swap the body.
                $response->setContent('');
                $response->headers->set('X-CSRF-Token', $this->csrfTokenService->getToken());
                $response->headers->set('HX-Reswap', 'none');
                $response->headers->set('HX-Reselect', 'nothing');
                // X-Toasts is an HTTP header (ISO-8859-1); escape non-ASCII to
                // \uXXXX so a localized message survives as ASCII and JSON.parse
                // restores it client-side. JSON_UNESCAPED_UNICODE here would render
                // a Cyrillic message as mojibake.
                $response->headers->set('X-Toasts', json_encode(
                    [[
                        'type' => 'error',
                        'message' => $message,
                        'duration' => 6000,
                        'dismissible' => true,
                    ]],
                    JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR,
                ));
            }

            return $response;
        }

        $response = $next($request);

        if ($this->isAsyncRequest($request)) {
            $response->headers->set('X-CSRF-Token', $this->csrfTokenService->getToken());
        }

        return $response;
    }

    protected function getRequestToken(FluteRequest $request): ?string
    {
        if ($this->isAsyncRequest($request)) {
            return (
                $this->headerToken($request, 'X-CSRF-Token') ?? $this->headerToken(
                    $request,
                    'x-csrf-token',
                ) ?? $this->inputToken($request, '_csrf_token') ?? $this->inputToken($request, 'x-csrf-token')
            );
        }

        return (
            $this->inputToken($request, '_csrf_token') ?? $this->headerToken(
                $request,
                'X-CSRF-Token',
            ) ?? $this->inputToken($request, 'x-csrf-token') ?? $this->headerToken($request, 'x-csrf-token')
        );
    }

    /** A guest's stateless token is valid in any browser, so another site could post it with a victim's cookies (login CSRF). */
    private function isCrossSite(FluteRequest $request): bool
    {
        if ($request->headers->get('Sec-Fetch-Site') === 'cross-site') {
            return true;
        }

        $origin = $request->headers->get('Origin');

        if ($origin === null || $origin === '') {
            return false;
        }

        $host = parse_url($origin, PHP_URL_HOST);

        if (!is_string($host)) {
            return true;
        }

        // A proxy that rewrites Host still serves the site's own address.
        $siteHost = parse_url((string) config('app.url'), PHP_URL_HOST);

        return (
            strcasecmp($host, $request->getHost()) !== 0
            && ( !is_string($siteHost) || strcasecmp($host, $siteHost) !== 0 )
        );
    }

    private function isAsyncRequest(FluteRequest $request): bool
    {
        return $request->isAjax() || $request->htmx()->isHtmxRequest();
    }

    private function headerToken(FluteRequest $request, string $key): ?string
    {
        return $this->normalizeToken($request->header($key));
    }

    private function inputToken(FluteRequest $request, string $key): ?string
    {
        return $this->normalizeToken($request->input($key));
    }

    private function normalizeToken(mixed $token): ?string
    {
        return is_string($token) && $token !== '' ? $token : null;
    }

    private function isInstalled(): bool
    {
        return is_installed();
    }

    private function shouldValidateToken(FluteRequest $request): bool
    {
        if ($request->isMethod('GET') || $request->isMethod('HEAD') || $request->isMethod('OPTIONS')) {
            return false;
        }

        $enabled = (bool) config('app.csrf_enabled');

        if (!$enabled && !is_debug()) {
            static $warned = false;
            if (!$warned) {
                \logs()->error(
                    'CSRF protection is disabled in production! Ignoring config and enforcing CSRF validation.',
                );
                $warned = true;
            }

            return true;
        }

        return $enabled;
    }

    private function isTokenValid(FluteRequest $request): bool
    {
        $token = $this->getRequestToken($request);

        if (!$token) {
            return false;
        }

        return $this->csrfTokenService->validateToken($token, !$this->isAuthenticated($request));
    }

    /**
     * Stateless tokens are refused only when there is an authority to protect: a bare guest session cookie is not one.
     * A guest page gets a stateless token before its session starts; refusing it would 403 every guest POST after.
     */
    private function isAuthenticated(FluteRequest $request): bool
    {
        if ($request->hasRememberToken()) {
            return true;
        }

        if (!$request->hasSessionCookie()) {
            return false;
        }

        try {
            return user()->isLoggedIn();
        } catch (\Throwable) {
            return true;
        }
    }
}
