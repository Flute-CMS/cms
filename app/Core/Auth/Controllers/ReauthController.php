<?php

declare(strict_types = 1);

namespace Flute\Core\Auth\Controllers;

use Flute\Core\Authorization\ElevationService;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Modules\Auth\Services\Support\CurrentPasswordGuard;
use Flute\Core\Router\Annotations\Get;
use Flute\Core\Router\Annotations\Post;
use Flute\Core\Services\AuditLogService;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Sudo-mode confirmation for {@see ElevationService}: the password, or the 2FA code when enrolled, opens an elevation window.
 *
 * Two doors onto one flow and one attempt budget: `/admin/reauth` returns only
 * into `/admin/*` ({@see sanitizeNext()}), `/reauth` into any path of this site
 * ({@see sanitizeSiteNext()}).
 */
final class ReauthController extends BaseController
{
    private const DEFAULT_NEXT = '/admin';

    private const ADMIN_ACTION = '/admin/reauth';

    private const SITE_ACTION = '/reauth';

    public function __construct(
        private ElevationService $elevation,
        private CurrentPasswordGuard $passwords,
        private ?AuditLogService $auditLog = null,
    ) {
    }

    #[Get(uri: '/admin/reauth', name: 'admin.reauth.show', middleware: ['auth'])]
    public function show(FluteRequest $request): Response
    {
        return $this->reauthPage(self::ADMIN_ACTION, $this->sanitizeNext($request->query->get('next')));
    }

    #[Post(uri: '/admin/reauth', name: 'admin.reauth.submit', middleware: ['auth', 'csrf'])]
    public function submit(FluteRequest $request): Response
    {
        return $this->confirm(
            $request,
            self::ADMIN_ACTION,
            $this->sanitizeNext($request->request->get('next') ?? $request->query->get('next')),
        );
    }

    #[Get(uri: '/reauth', name: 'reauth.show', middleware: ['auth'])]
    public function showOnSite(FluteRequest $request): Response
    {
        return $this->reauthPage(self::SITE_ACTION, $this->sanitizeSiteNext($request->query->get('next')));
    }

    #[Post(uri: '/reauth', name: 'reauth.submit', middleware: ['auth', 'csrf'])]
    public function submitOnSite(FluteRequest $request): Response
    {
        return $this->confirm(
            $request,
            self::SITE_ACTION,
            $this->sanitizeSiteNext($request->request->get('next') ?? $request->query->get('next')),
        );
    }

    /**
     * An account without a password or a second factor confirms itself by signing in again through the identity
     * it was made with. The sign-in itself runs on the provider's registered return address.
     *
     * A form post only: a link would let a page elsewhere start it in the visitor's browser, and a provider that
     * answers without asking would then open the window for whoever else holds this session.
     */
    #[Post(uri: '/reauth/social/{provider}', name: 'reauth.social', middleware: ['auth', 'csrf'])]
    public function startSocial(FluteRequest $request, string $provider): Response
    {
        $next = $this->sanitizeSiteNext($request->request->get('next'));
        $known = $this->elevation->socialProvider();

        if (!$this->elevation->isEnabled() || $this->elevation->isElevated()) {
            return new RedirectResponse($next, Response::HTTP_FOUND);
        }

        if ($known === null || strcasecmp($known, $provider) !== 0) {
            return $this->reauthPage(self::SITE_ACTION, $next, 'auth.reauth.no_factor', Response::HTTP_FORBIDDEN);
        }

        session()->set(ElevationService::SOCIAL_REAUTH_KEY, ['provider' => $known, 'next' => $next, 'at' => time()]);

        // A page, not a redirect: every hop of a redirect still counts as this form's submission, and the site's
        // form-action policy would stop it at the provider's address.
        $target = htmlspecialchars((string) url('/social/' . rawurlencode($known)), ENT_QUOTES);
        $label = htmlspecialchars((string) __('auth.reauth.social_button', ['provider' => $known]), ENT_QUOTES);

        return new Response(
            '<!doctype html><meta charset="utf-8"><meta http-equiv="refresh" content="0;url='
            . $target
            . '">'
            . '<a href="'
            . $target
            . '">'
            . $label
            . '</a>',
            Response::HTTP_OK,
            ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store'],
        );
    }

    private function confirm(FluteRequest $request, string $action, string $next): Response
    {
        if (!$this->elevation->isEnabled() || $this->elevation->isElevated()) {
            return $this->confirmed($request, $next);
        }

        $method = $this->elevation->method();

        if ($method === 'none') {
            return $this->refused($request, $action, $next, 'auth.reauth.no_factor', Response::HTTP_FORBIDDEN);
        }

        // Spent before any verify: the 2FA code is 6 digits, and the password shares the budget of the other current-password checks.
        try {
            if ($method === '2fa') {
                throttler()->throttle(['action' => 'reauth', 'user' => (string) user()->id], 5, 300, 2);
            } else {
                $this->passwords->spend(
                    (int) user()->id,
                    CurrentPasswordGuard::sessionSource(session()->getId()),
                    (string) $request->getClientIp(),
                );
            }
        } catch (TooManyRequestsException $e) {
            $response = $this->refused(
                $request,
                $action,
                $next,
                'auth.reauth.too_many_attempts',
                Response::HTTP_TOO_MANY_REQUESTS,
            );
            $response->headers->set('Retry-After', (string) max(1, (int) $e->getEstimatedWaitingTime()));

            return $response;
        }

        $secret = trim((string) $request->request->get($method === '2fa' ? 'code' : 'password', ''));

        if ($secret === '') {
            return $this->refused(
                $request,
                $action,
                $next,
                'auth.reauth.required_' . $method,
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        $confirmed = $method === '2fa'
            ? $this->elevation->confirm(null, $secret)
            : $this->elevation->confirm($secret, null);

        if (!$confirmed) {
            $this->recordFailure($request);

            return $this->refused(
                $request,
                $action,
                $next,
                'auth.reauth.invalid_' . $method,
                Response::HTTP_UNAUTHORIZED,
            );
        }

        return $this->confirmed($request, $next);
    }

    public function sanitizeNext(mixed $raw): string
    {
        $next = $this->internalPath($raw);
        $path = $next === null ? '' : (string) strtok($next, '?');

        // Exactly `/admin` or under `/admin/`: a bare prefix match would pass
        // `/administrator`, `/admin-x`, `/admin@evil` — different URL spaces.
        return $path === '/admin' || str_starts_with($path, '/admin/') ? $next : self::DEFAULT_NEXT;
    }

    /** Any path of this site; `/` when the value is not one. */
    public function sanitizeSiteNext(mixed $raw): string
    {
        return $this->internalPath($raw) ?? '/';
    }

    /** Path (+ query) on this origin, or null: no scheme, host, backslash or dot segment. */
    private function internalPath(mixed $raw): ?string
    {
        if (!is_string($raw) || $raw === '') {
            return null;
        }

        if (str_starts_with($raw, '//') || str_contains($raw, '\\')) {
            return null;
        }

        if (preg_match('#^[a-z][a-z0-9+.\-]*:#i', $raw) === 1) {
            return null;
        }

        $parts = parse_url($raw);
        if (!is_array($parts) || isset($parts['host']) || isset($parts['scheme'])) {
            return null;
        }

        $path = $parts['path'] ?? '';
        if (!is_string($path) || !str_starts_with($path, '/')) {
            return null;
        }

        // Decode to a fixed point, so double-encoded traversal (`/admin/%252e%252e/x`) collapses before the segment scan.
        $decoded = $path;
        $maxRounds = 4;
        while ($maxRounds-- > 0) {
            $next = rawurldecode($decoded);
            if ($next === $decoded) {
                break;
            }
            $decoded = $next;
        }

        // A literal `%` left after decode is a malformed / over-encoded payload.
        if (str_contains($decoded, '%') || str_contains($decoded, '\\') || str_starts_with($decoded, '//')) {
            return null;
        }

        // Browsers drop tabs and newlines from a URL: `/<tab>/evil.com` is `//evil.com` to them.
        if (preg_match('/[\x00-\x20\x7f]/', $raw . $decoded) === 1) {
            return null;
        }

        foreach (explode('/', $decoded) as $segment) {
            if ($segment === '..' || $segment === '.') {
                return null;
            }
        }

        $rebuilt = $path;
        if (isset($parts['query']) && is_string($parts['query']) && $parts['query'] !== '') {
            $rebuilt .= '?' . $parts['query'];
        }

        return $rebuilt;
    }

    private function confirmed(FluteRequest $request, string $next): Response
    {
        if ($request->expectsJson() || $request->isAjax()) {
            return $this->json(['ok' => true, 'next' => $next]);
        }

        return new RedirectResponse($next, Response::HTTP_FOUND);
    }

    private function refused(FluteRequest $request, string $action, string $next, string $key, int $status): Response
    {
        if ($request->expectsJson() || $request->isAjax()) {
            return $this->json(['error' => __($key), 'key' => $key], $status);
        }

        return $this->reauthPage($action, $next, $key, $status);
    }

    private function reauthPage(
        string $action,
        string $next,
        ?string $error = null,
        int $status = Response::HTTP_OK,
    ): Response {
        return new Response(
            (string) view('flute::pages.reauth', [
                'action' => $action,
                'next' => $next,
                'method' => $this->elevation->method(),
                'social' => $this->elevation->socialProvider(),
                'error' => $error,
            ]),
            $status,
            ['Content-Type' => 'text/html; charset=UTF-8'],
        );
    }

    private function recordFailure(FluteRequest $request): void
    {
        try {
            $this->auditLog?->record(
                'auth.reauth.failure',
                'user',
                user()->getCurrentUser()?->id,
                [
                    'ua' => mb_substr((string) $request->headers->get('User-Agent', ''), 0, 255, 'UTF-8'),
                ],
                user()->getCurrentUser(),
            );
        } catch (Throwable $e) {
            logs()->warning($e);
        }
    }
}
