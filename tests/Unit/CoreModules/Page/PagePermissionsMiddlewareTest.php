<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Page\Middlewares {
    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key): string
        {
            return $key;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\user')) {
        function user(): object
        {
            return new class() {
                public function can(string $permission): bool
                {
                    $GLOBALS['page_permission_can_calls'][] = $permission;

                    return in_array($permission, $GLOBALS['page_permission_allowed'] ?? [], true);
                }
            };
        }
    }
}

namespace Flute\Core\Support {
    use Symfony\Component\HttpFoundation\JsonResponse;

    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key): string
        {
            return $key;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\request')) {
        function request(): FluteRequest
        {
            return $GLOBALS['page_permission_support_request'] ?? FluteRequest::create('/admin/pages');
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\json')) {
        function json($data, int $status = 200, array $headers = [], bool $json = false): JsonResponse
        {
            return new JsonResponse($data, $status, $headers, $json);
        }
    }
}

namespace Flute\Tests\Unit\CoreModules\Page {
    use Flute\Core\Modules\Page\Middlewares\PagePermissionsMiddleware;
    use Flute\Core\Support\FluteRequest;
    use Flute\Tests\Support\FluteTestCase;
    use Symfony\Component\HttpFoundation\Response;

    final class PagePermissionsMiddlewareTest extends FluteTestCase
    {
        protected function tearDown(): void
        {
            $GLOBALS['page_permission_allowed'] = [];
            $GLOBALS['page_permission_can_calls'] = [];
            unset($GLOBALS['page_permission_support_request']);
        }

        public function test_empty_or_blank_permission_list_skips_permission_checks(): void
        {
            $response = ( new PagePermissionsMiddleware() )->handle(
                FluteRequest::create('/admin/pages'),
                static fn(FluteRequest $request): Response => new Response('next', 209),
                '',
                '   ',
            );

            self::assertSame(209, $response->getStatusCode());
            self::assertSame('next', $response->getContent());
            self::assertSame([], $GLOBALS['page_permission_can_calls'] ?? []);
        }

        public function test_admin_boss_permission_bypasses_specific_page_permissions(): void
        {
            $GLOBALS['page_permission_allowed'] = ['admin.boss'];

            $response = ( new PagePermissionsMiddleware() )->handle(
                FluteRequest::create('/admin/pages'),
                static fn(FluteRequest $request): Response => new Response('next', 209),
                'page.edit',
            );

            self::assertSame(209, $response->getStatusCode());
            self::assertSame(['admin.boss'], $GLOBALS['page_permission_can_calls']);
        }

        public function test_any_matching_page_permission_allows_the_request(): void
        {
            $GLOBALS['page_permission_allowed'] = ['page.edit'];

            $response = ( new PagePermissionsMiddleware() )->handle(
                FluteRequest::create('/admin/pages'),
                static fn(FluteRequest $request): Response => new Response('next', 209),
                'page.view',
                'page.edit',
            );

            self::assertSame(209, $response->getStatusCode());
            self::assertSame(['admin.boss', 'page.view', 'page.edit'], $GLOBALS['page_permission_can_calls']);
        }

        public function test_missing_page_permissions_fail_closed_with_forbidden_response(): void
        {
            $GLOBALS['page_permission_allowed'] = [];
            $GLOBALS['page_permission_support_request'] = FluteRequest::create(
                '/admin/pages',
                'GET',
                [],
                [],
                [],
                [
                    'HTTP_ACCEPT' => 'application/json',
                ],
            );

            $response = ( new PagePermissionsMiddleware() )->handle(
                FluteRequest::create('/admin/pages'),
                static fn(FluteRequest $request): Response => new Response('should-not-run', 209),
                'page.view',
                'page.edit',
            );

            self::assertSame(403, $response->getStatusCode());
            self::assertSame(['error' => 'def.access_denied'], json_decode((string) $response->getContent(), true));
            self::assertSame(['admin.boss', 'page.view', 'page.edit'], $GLOBALS['page_permission_can_calls']);
        }
    }
}
