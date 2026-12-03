<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Modules\Payments\Controllers\PaymentsApiController;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Throwable;

/**
 * Pins the CSRF exclusion on the PSP webhook route: PSPs cannot send a token, so withoutMiddleware('csrf') must stay explicit.
 * The provider skips route registration under CLI, so the real payments routes are loaded against the live router here.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PaymentWebhookCsrfTest extends IntegrationTestCase
{
    public function test_webhook_route_is_explicitly_excluded_from_global_csrf(): void
    {
        $app = $this->bootApp('/api/lk/handle/NoSuchGateway', 'POST');

        /** @var RouterInterface $router */
        $router = $app->get(RouterInterface::class);

        // Register the real attribute routes (the provider skips this under CLI).
        $router->registerAttributeRoutesFromClass(PaymentsApiController::class);

        $route = $router->getRoutes()->get($this->resolveWebhookRouteName($router));

        self::assertNotNull($route, 'Payment webhook route /api/lk/handle/{gateway} must be registered.');

        $excluded = (array) $route->getDefault('_excluded_middleware');
        $applied = (array) $route->getDefault('_middleware');

        // The exclusion must be EXPLICIT (the documented withoutMiddleware('csrf')),
        // not merely the implicit absence of a csrf middleware on the route.
        self::assertContains(
            'csrf',
            $excluded,
            'Payment webhook route must explicitly exclude csrf via withoutMiddleware().',
        );

        self::assertNotContains('csrf', $applied);
    }

    /**
     * A PSP callback reaches PaymentProcessor (proved by its exception), not the global CSRF gate.
     */
    public function test_webhook_post_reaches_processor_and_is_not_blocked_by_global_csrf(): void
    {
        $app = $this->bootApp('/api/lk/handle/NoSuchGateway', 'POST');

        /** @var RouterInterface $router */
        $router = $app->get(RouterInterface::class);

        // Register the real attribute routes (the provider skips this under CLI).
        $router->registerAttributeRoutesFromClass(PaymentsApiController::class);

        // A genuine PSP callback: unsafe POST with NO _csrf_token.
        $request = FluteRequest::create('/api/lk/handle/NoSuchGateway', 'POST', server: [
            'HTTP_ACCEPT' => 'application/json',
        ]);
        $app->bind(FluteRequest::class, $request);

        try {
            $response = $router->dispatch($request);

            // Debug 500 carries the original exception class in its payload: that is the proof the processor was reached.
            self::assertSame(
                500,
                $response->getStatusCode(),
                'Webhook must reach PaymentProcessor (debug 500), not be CSRF-blocked (403).',
            );
            // FQCN arrives JSON-escaped (\\) in the debug payload — pin the short name.
            self::assertStringContainsString('PaymentException', (string) $response->getContent());
            self::assertStringContainsString('Gateway does not exist', (string) $response->getContent());
        } catch (PaymentException $e) {
            self::assertStringContainsString('Gateway does not exist', $e->getMessage());
        } catch (Throwable $e) {
            self::fail(sprintf(
                'Webhook dispatch threw %s ("%s") instead of PaymentException; '
                . 'expected the request to reach PaymentProcessor uninterrupted by CSRF.',
                $e::class,
                $e->getMessage(),
            ));
        }

        // Negative control: the global CSRF gate is live in this boot, so the webhook passes only through withoutMiddleware('csrf').
        $guardedRequest = FluteRequest::create('/api/search/csrf-gate-probe', 'POST', server: [
            'HTTP_ACCEPT' => 'application/json',
        ]);
        $app->bind(FluteRequest::class, $guardedRequest);

        $guardedResponse = $router->dispatch($guardedRequest);

        self::assertSame(
            403,
            $guardedResponse->getStatusCode(),
            'Global CSRF gate must be active in this boot (control route should 403), '
            . 'otherwise the webhook pass-through proves nothing.',
        );
    }

    private function resolveWebhookRouteName(RouterInterface $router): string
    {
        foreach ($router->getRoutes() as $name => $route) {
            if ($route->getPath() === '/api/lk/handle/{gateway}') {
                return $name;
            }
        }

        self::fail('Payment webhook route /api/lk/handle/{gateway} was not registered by PaymentsApiController.');
    }
}
