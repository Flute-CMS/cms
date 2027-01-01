<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Modules\Payments\Controllers\TransferProofController;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Services\CsrfTokenService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CoreHttpFlowContractTest extends IntegrationTestCase
{
    public function test_utility_routes_are_excluded_from_the_sitemap(): void
    {
        $routes = $this->bootApp('/')->get(RouterInterface::class)->getRoutes();

        foreach (['auth.owner-recovery', 'header.item', 'header.balance'] as $name) {
            self::assertTrue($routes->get($name)?->getDefault('_noindex'), $name);
        }
    }

    public function test_unsafe_admin_api_routes_are_csrf_protected(): void
    {
        $routes = $this->bootApp('/admin')->get(RouterInterface::class)->getRoutes();

        foreach ($routes as $name => $route) {
            $path = $route->getPath();
            $unsafeMethods = array_diff($route->getMethods(), ['GET', 'HEAD', 'OPTIONS']);
            if ($unsafeMethods === [] || !str_starts_with($path, '/admin/api/')) {
                continue;
            }

            self::assertContains('csrf', (array) $route->getDefault('_middleware'), "{$name} {$path} misses csrf.");
        }
    }

    public function test_htmx_post_to_auth_route_redirects_to_login_without_error_page_swap(): void
    {
        $app = $this->bootApp('/logout', 'POST');
        $request = FluteRequest::create('/logout', 'POST', server: [
            'HTTP_HX_REQUEST' => 'true',
        ]);
        $app->bind(FluteRequest::class, $request);

        $response = $app->get(RouterInterface::class)->dispatch($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('/login', $response->headers->get('HX-Redirect'));
        self::assertSame('', (string) $response->getContent());
    }

    public function test_missing_json_route_returns_404_json_response_without_throwing(): void
    {
        $app = $this->bootApp('/missing-core-flow-route');
        $request = FluteRequest::create('/missing-core-flow-route', 'GET', server: [
            'HTTP_ACCEPT' => 'application/json',
        ]);
        $app->bind(FluteRequest::class, $request);

        $response = $app->get(RouterInterface::class)->dispatch($request);

        self::assertSame(404, $response->getStatusCode());
        self::assertJson((string) $response->getContent());
        self::assertArrayHasKey('error', json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR));
    }

    public function test_public_core_post_endpoint_rejects_missing_csrf_before_controller_logic(): void
    {
        $app = $this->bootApp('/api/search/core-flow', 'POST');
        $request = FluteRequest::create('/api/search/core-flow', 'POST', server: [
            'HTTP_ACCEPT' => 'application/json',
        ]);
        $app->bind(FluteRequest::class, $request);

        $response = $app->get(RouterInterface::class)->dispatch($request);

        self::assertSame(403, $response->getStatusCode());
        self::assertJson((string) $response->getContent());
        self::assertArrayHasKey('error', json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR));
    }

    public function test_post_route_without_its_own_csrf_gets_the_global_one(): void
    {
        $app = $this->bootApp('/payment/core-flow/proof', 'POST');
        // Payment routes are registered on the web only; a test runs in the CLI.
        $app->get(RouterInterface::class)->registerAttributeRoutesFromClass(TransferProofController::class);
        $request = FluteRequest::create('/payment/core-flow/proof', 'POST', server: [
            'HTTP_ACCEPT' => 'application/json',
        ]);
        $app->bind(FluteRequest::class, $request);

        $response = $app->get(RouterInterface::class)->dispatch($request);

        self::assertSame(403, $response->getStatusCode());
    }

    public function test_translation_api_reaches_controller_with_valid_csrf_and_rejects_bad_payload(): void
    {
        $response = $this->dispatchWithCsrf('/api/translate', 'POST', [
            'translations' => 'not-an-array',
        ]);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(
            ['error' => 'Translations is required'],
            json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR),
        );
    }

    public function test_translation_api_filters_mixed_batch_without_losing_client_identity(): void
    {
        $response = $this->dispatchWithCsrf('/api/translate', 'POST', [
            'translations' => [
                'skip_scalar' => 'broken',
                'skip_missing_phrase' => ['replace' => ['name' => 'Alice']],
                'valid' => [
                    'phrase' => 'def.page_not_found',
                    'replace' => ['name' => 'Alice', 'nested' => ['drop' => true]],
                    'clientId' => 123,
                    'locale' => '__unknown__',
                ],
            ],
        ]);

        self::assertSame(200, $response->getStatusCode());
        $payload = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertCount(1, $payload);
        self::assertSame('def.page_not_found', $payload[0]['key'] ?? null);
        self::assertSame('123', $payload[0]['clientId'] ?? null);
        self::assertIsString($payload[0]['result'] ?? null);
    }

    public function test_search_api_reaches_controller_with_valid_csrf_and_rejects_abusive_query(): void
    {
        $query = str_repeat('a', 129);

        $response = $this->dispatchWithCsrf('/api/search/' . $query, 'POST');

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(
            ['error' => 'Invalid query'],
            json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR),
        );
    }

    public function test_admin_icon_api_denies_guest_json_requests_without_touching_icon_storage(): void
    {
        $app = $this->bootApp('/admin/api/icons/search', 'GET');
        $request = FluteRequest::create(
            '/admin/api/icons/search',
            'GET',
            [
                'q' => 'x',
                'prefix' => '../../storage',
            ],
            server: [
                'HTTP_ACCEPT' => 'application/json',
            ],
        );
        $app->bind(FluteRequest::class, $request);

        $response = $app->get(RouterInterface::class)->dispatch($request);

        self::assertSame(401, $response->getStatusCode());
        self::assertJson((string) $response->getContent());
        self::assertArrayHasKey('error', json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR));
    }

    /**
     * GHSA-gmgm-6h9p-pj64: the csrf middleware skips safe methods, so /live refuses actions on anything but POST.
     */
    #[DataProvider('safeMethodsProvider')]
    public function test_live_endpoint_refuses_component_actions_on_safe_methods(string $method): void
    {
        $uri = '/live?component=profile-edit-main/saveMain&email=attacker@evil.com';
        $app = $this->bootApp($uri, $method);
        $request = FluteRequest::create($uri, $method);
        $app->bind(FluteRequest::class, $request);

        self::assertSame(405, $app->get(RouterInterface::class)->dispatch($request)->getStatusCode());
    }

    public static function safeMethodsProvider(): array
    {
        return ['GET' => ['GET'], 'HEAD' => ['HEAD']];
    }

    public function test_live_route_is_not_registered_for_arbitrary_methods(): void
    {
        $live = $this->bootApp('/live')->get(RouterInterface::class)->getRoutes()->get('yoyo.update');

        self::assertNotNull($live, 'The live component route is missing.');
        // HEAD is implied by GET; POST must be the only state-changing method that reaches the dispatcher.
        self::assertSame(
            ['POST'],
            array_values(array_diff($live->getMethods(), ['GET', 'HEAD', 'OPTIONS'])),
            'The live route must never be registered via any().',
        );
    }

    private function dispatchWithCsrf(
        string $uri,
        string $method,
        array $parameters = [],
    ): \Symfony\Component\HttpFoundation\Response {
        $app = $this->bootApp($uri, $method);
        $token = $app->get(CsrfTokenService::class)->getToken();
        $request = FluteRequest::create($uri, $method, $parameters + ['_csrf_token' => $token], server: [
            'HTTP_ACCEPT' => 'application/json',
        ]);
        $app->bind(FluteRequest::class, $request);

        return $app->get(RouterInterface::class)->dispatch($request);
    }
}
