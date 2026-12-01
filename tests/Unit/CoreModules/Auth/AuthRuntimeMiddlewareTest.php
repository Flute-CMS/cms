<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Middlewares {
    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(string $key, mixed $default = null): mixed
        {
            return AuthMiddlewareTestRuntime::$config[$key] ?? $default;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\route')) {
        function route(string $name): string
        {
            return '/' . $name;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\social')) {
        function social(): object
        {
            return AuthMiddlewareTestRuntime::$social;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\user')) {
        function user(): object
        {
            return AuthMiddlewareTestRuntime::$user;
        }
    }

    final class AuthMiddlewareTestRuntime
    {
        public static array $config = [];

        public static object $social;

        public static object $user;
    }
}

namespace Flute\Tests\Unit\CoreModules\Auth {
    use Flute\Core\Modules\Auth\Middlewares\AuthMiddlewareTestRuntime;
    use Flute\Core\Modules\Auth\Middlewares\IsAuthenticatedMiddleware;
    use Flute\Core\Modules\Auth\Middlewares\ModalAuthMiddleware;
    use Flute\Core\Modules\Auth\Middlewares\StandardAuthMiddleware;
    use Flute\Core\Support\ErrorHandler;
    use Flute\Core\Support\FluteRequest;
    use Flute\Tests\Support\FluteTestCase;
    use Symfony\Component\HttpFoundation\Response;

    final class AuthRuntimeMiddlewareTest extends FluteTestCase
    {
        protected function setUp(): void
        {
            parent::setUp();

            AuthMiddlewareTestRuntime::$config = [
                'auth.only_modal' => false,
                'auth.only_social' => false,
            ];
            AuthMiddlewareTestRuntime::$social = new class {
                public bool $empty = false;

                public function isEmpty(): bool
                {
                    return $this->empty;
                }
            };
            AuthMiddlewareTestRuntime::$user = new class {
                public bool $loggedIn = false;

                public function isLoggedIn(): bool
                {
                    return $this->loggedIn;
                }
            };
        }

        public function test_standard_auth_is_blocked_when_only_social_has_providers(): void
        {
            AuthMiddlewareTestRuntime::$config['auth.only_social'] = true;
            AuthMiddlewareTestRuntime::$social->empty = false;

            $response = ( new TestableStandardAuthMiddleware() )->handle($this->request(), $this->next());

            self::assertSame(404, $response->getStatusCode());
        }

        public function test_standard_auth_falls_back_when_only_social_has_no_providers(): void
        {
            AuthMiddlewareTestRuntime::$config['auth.only_social'] = true;
            AuthMiddlewareTestRuntime::$social->empty = true;

            $response = ( new TestableStandardAuthMiddleware() )->handle($this->request(), $this->next());

            self::assertSame('next', $response->getContent());
        }

        /** The /wire login action reuses this gate, so it must match the page matrix. */
        public function test_standard_auth_allowed_matrix(): void
        {
            self::assertTrue(StandardAuthMiddleware::standardAuthAllowed());

            AuthMiddlewareTestRuntime::$config['auth.only_social'] = true;
            self::assertFalse(StandardAuthMiddleware::standardAuthAllowed());

            AuthMiddlewareTestRuntime::$social->empty = true;
            self::assertTrue(StandardAuthMiddleware::standardAuthAllowed());

            AuthMiddlewareTestRuntime::$config['app.auth_enabled'] = false;
            self::assertFalse(StandardAuthMiddleware::standardAuthAllowed());
        }

        public function test_modal_auth_blocks_regular_navigation_but_allows_htmx_fragment(): void
        {
            AuthMiddlewareTestRuntime::$config['auth.only_modal'] = true;

            $middleware = new TestableModalAuthMiddleware();

            self::assertSame(404, $middleware->handle($this->request(), $this->next())->getStatusCode());
            self::assertSame('next', $middleware->handle($this->request(true), $this->next())->getContent());
        }

        public function test_expired_htmx_session_redirects_to_login_instead_of_swapping_error_page(): void
        {
            AuthMiddlewareTestRuntime::$user->loggedIn = false;

            $response = ( new TestableIsAuthenticatedMiddleware() )->handle($this->request(true), $this->next());

            self::assertSame(200, $response->getStatusCode());
            self::assertSame('/login', $response->headers->get('HX-Redirect'));
            self::assertSame('', $response->getContent());
        }

        private function request(bool $htmx = false): FluteRequest
        {
            return FluteRequest::create('/login', 'GET', server: $htmx ? ['HTTP_HX_REQUEST' => 'true'] : []);
        }

        private function next(): callable
        {
            return static fn(FluteRequest $request): Response => new Response('next');
        }
    }

    final class TestableStandardAuthMiddleware extends StandardAuthMiddleware
    {
        protected function error(): ErrorHandler
        {
            return new TestableAuthErrorHandler($this);
        }

        public function respondWithError(?string $message = null, int $status = 403): Response
        {
            return new Response($message ?? '', $status);
        }
    }

    final class TestableModalAuthMiddleware extends ModalAuthMiddleware
    {
        protected function error(): ErrorHandler
        {
            return new TestableAuthErrorHandler($this);
        }

        public function respondWithError(?string $message = null, int $status = 403): Response
        {
            return new Response($message ?? '', $status);
        }
    }

    final class TestableIsAuthenticatedMiddleware extends IsAuthenticatedMiddleware
    {
        protected function error(): ErrorHandler
        {
            return new TestableAuthErrorHandler($this);
        }

        public function respondWithError(?string $message = null, int $status = 403): Response
        {
            return new Response($message ?? '', $status);
        }
    }

    final class TestableAuthErrorHandler extends ErrorHandler
    {
        public function notFound(?string $message = null): Response
        {
            return new Response($message ?? '', 404);
        }
    }
}
