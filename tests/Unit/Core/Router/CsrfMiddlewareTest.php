<?php

declare(strict_types = 1);

namespace {
    require_once dirname(__DIR__, 3) . '/Support/translator_stub.php';
}

namespace Flute\Core\Router\Middlewares {
    if (!function_exists(__NAMESPACE__ . '\\is_installed')) {
        function is_installed(): bool
        {
            return true;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(string $key): mixed
        {
            return $key === 'app.csrf_enabled' ? true : null;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\is_debug')) {
        function is_debug(): bool
        {
            return false;
        }
    }
}

namespace Flute\Core\Support {
    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(string $key): mixed
        {
            return $key === 'app.session' ? [] : null;
        }
    }
}

namespace Flute\Tests\Unit\Core\Router {
    use Flute\Core\Router\Middlewares\CsrfMiddleware;
    use Flute\Core\Services\CsrfTokenService;
    use Flute\Core\Support\FluteRequest;
    use Flute\Tests\Support\FluteTestCase;
    use Symfony\Component\HttpFoundation\Response;
    use Symfony\Component\Security\Csrf\CsrfToken;
    use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

    final class CsrfMiddlewareTest extends FluteTestCase
    {
        public function test_htmx_request_prefers_rotated_header_token_over_stale_form_token(): void
        {
            $csrf = new RecordingCsrfTokenService(true);
            $middleware = new TestableCsrfMiddleware($csrf);
            $request = FluteRequest::create('/login', 'POST', ['_csrf_token' => 'stale-token']);
            $request->headers->set('HX-Request', 'true');
            $request->headers->set('X-CSRF-Token', 'fresh-token');

            $response = $middleware->handle($request, static fn(): Response => new Response('next'));

            self::assertSame(200, $response->getStatusCode());
            self::assertSame('next', $response->getContent());
            self::assertSame('fresh-token', $csrf->validatedToken);
            self::assertSame(1, $csrf->generated);
        }

        public function test_htmx_expired_csrf_rotates_token_and_prevents_error_page_swap(): void
        {
            $csrf = new RecordingCsrfTokenService(false);
            $middleware = new TestableCsrfMiddleware($csrf);
            $request = FluteRequest::create('/login', 'POST', ['_csrf_token' => 'expired-token']);
            $request->headers->set('HX-Request', 'true');

            $response = $middleware->handle($request, static fn(): Response => new Response('next'));

            self::assertSame(403, $response->getStatusCode());
            self::assertSame('rotated-token', $response->headers->get('X-CSRF-Token'));
            self::assertSame('none', $response->headers->get('HX-Reswap'));
            self::assertSame(1, $csrf->refreshes);

            $toasts = json_decode((string) $response->headers->get('X-Toasts'), true);
            self::assertIsArray($toasts);
            self::assertSame('error', $toasts[0]['type'] ?? null);
            self::assertSame('def.csrf_expired', $toasts[0]['message'] ?? null);
        }

        public function test_htmx_login_retry_uses_rotated_header_even_when_form_hidden_token_stays_stale(): void
        {
            $csrf = new RecordingCsrfTokenService(false);
            $middleware = new TestableCsrfMiddleware($csrf);

            $firstRequest = FluteRequest::create('/login', 'POST', ['_csrf_token' => 'expired-hidden-token']);
            $firstRequest->headers->set('HX-Request', 'true');

            $firstResponse = $middleware->handle($firstRequest, static fn(): Response => new Response('logged-in'));

            self::assertSame(403, $firstResponse->getStatusCode());
            self::assertSame('rotated-token', $firstResponse->headers->get('X-CSRF-Token'));
            self::assertSame('expired-hidden-token', $csrf->validatedToken);

            $csrf->valid = true;
            $retryRequest = FluteRequest::create('/login', 'POST', ['_csrf_token' => 'expired-hidden-token']);
            $retryRequest->headers->set('HX-Request', 'true');
            $retryRequest->headers->set('X-CSRF-Token', (string) $firstResponse->headers->get('X-CSRF-Token'));

            $retryResponse = $middleware->handle($retryRequest, static fn(): Response => new Response('logged-in'));

            self::assertSame(200, $retryResponse->getStatusCode());
            self::assertSame('logged-in', $retryResponse->getContent());
            self::assertSame('rotated-token', $csrf->validatedToken);
            self::assertSame('rotated-token', $retryResponse->headers->get('X-CSRF-Token'));
        }

        public function test_cookieless_guest_may_post_with_a_stateless_token(): void
        {
            $csrf = new RecordingCsrfTokenService(true);
            ( new TestableCsrfMiddleware($csrf) )->handle(FluteRequest::create('/api/translate', 'POST', [
                '_csrf_token' => 'stateless:1:a:b',
            ]), static fn(): Response => new Response('next'));

            self::assertTrue($csrf->allowedStateless);
        }

        public function test_remember_token_forbids_stateless_tokens(): void
        {
            $csrf = new RecordingCsrfTokenService(true);
            ( new TestableCsrfMiddleware($csrf) )->handle(
                FluteRequest::create(
                    '/api/translate',
                    'POST',
                    ['_csrf_token' => 'stateless:1:a:b'],
                    ['remember_token' => 'x'],
                ),
                static fn(): Response => new Response('next'),
            );

            self::assertFalse($csrf->allowedStateless);
        }

        public function test_a_valid_token_posted_from_another_site_is_refused(): void
        {
            $middleware = new TestableCsrfMiddleware(new RecordingCsrfTokenService(true));
            $post = static function (array $headers): FluteRequest {
                $request = FluteRequest::create('https://flute.test/wire', 'POST', [
                    '_csrf_token' => 'stateless:1:a:b',
                ]);
                foreach ($headers as $name => $value) {
                    $request->headers->set($name, $value);
                }

                return $request;
            };
            $next = static fn(): Response => new Response('next');

            self::assertSame(
                403,
                $middleware->handle($post(['Origin' => 'https://evil.example']), $next)->getStatusCode(),
            );
            self::assertSame(403, $middleware->handle($post(['Origin' => 'null']), $next)->getStatusCode());
            self::assertSame(
                403,
                $middleware->handle($post(['Sec-Fetch-Site' => 'cross-site']), $next)->getStatusCode(),
            );
            self::assertSame(
                200,
                $middleware->handle($post(['Origin' => 'https://flute.test']), $next)->getStatusCode(),
            );
            self::assertSame(200, $middleware->handle($post([]), $next)->getStatusCode());
        }

        public function test_session_cookie_with_unknown_login_state_stays_strict(): void
        {
            // No user() in this unit context: the middleware must fall back to strict.
            $csrf = new RecordingCsrfTokenService(true);
            ( new TestableCsrfMiddleware($csrf) )->handle(
                FluteRequest::create(
                    '/api/translate',
                    'POST',
                    ['_csrf_token' => 'stateless:1:a:b'],
                    ['flute_session' => 'x'],
                ),
                static fn(): Response => new Response('next'),
            );

            self::assertFalse($csrf->allowedStateless);
        }
    }

    final class TestableCsrfMiddleware extends CsrfMiddleware
    {
        public function respondWithError(?string $message = null, int $status = 403): Response
        {
            return new Response($message ?? '', $status);
        }
    }

    final class RecordingCsrfTokenService extends CsrfTokenService
    {
        public ?string $validatedToken = null;

        public ?bool $allowedStateless = null;

        public int $refreshes = 0;

        public int $generated = 0;

        public function __construct(
            public bool $valid,
        ) {
            parent::__construct(new NullCsrfTokenManager());
        }

        public function getToken(?string $tokenId = null): string
        {
            $this->generated++;

            return 'rotated-token';
        }

        public function refreshToken(?string $tokenId = null): void
        {
            $this->refreshes++;
        }

        public function validateToken(string $token, bool $allowStateless = true): bool
        {
            $this->validatedToken = $token;
            $this->allowedStateless = $allowStateless;

            return $this->valid;
        }
    }

    final class NullCsrfTokenManager implements CsrfTokenManagerInterface
    {
        public function getToken(string $tokenId): CsrfToken
        {
            return new CsrfToken($tokenId, 'token');
        }

        public function refreshToken(string $tokenId): CsrfToken
        {
            return new CsrfToken($tokenId, 'token');
        }

        public function removeToken(string $tokenId): ?string
        {
            return null;
        }

        public function isTokenValid(CsrfToken $token): bool
        {
            return true;
        }
    }
}
