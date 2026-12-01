<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments;

use ArrayObject;
use Flute\Core\Modules\Payments\Controllers\PaymentsApiController;
use Flute\Core\Modules\Payments\Exceptions\InvoiceAlreadyPaidException;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Exceptions\RetryLater;
use Flute\Core\Modules\Payments\Gateway\LegacyDriverBridge;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\RecordingProcessor;
use ReflectionMethod;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

require_once __DIR__ . '/Gateway/Fixtures/helpers.php';

/**
 * The canonical webhook address and GET on the legacy one answer as POST /api/lk/handle/{gateway}.
 */
final class GatewayWebhookRoutesTest extends FluteTestCase
{
    public function test_every_webhook_route_opts_out_of_csrf(): void
    {
        $routes = [];

        foreach (['handle', 'webhook'] as $method) {
            $attributes = ( new ReflectionMethod(PaymentsApiController::class, $method) )->getAttributes(
                Route::class,
                \ReflectionAttribute::IS_INSTANCEOF,
            );

            foreach ($attributes as $attribute) {
                $route = $attribute->newInstance();
                $routes[implode('|', $route->getMethods()) . ' ' . $route->getUri()] = $route->getWithoutMiddleware();
            }
        }

        self::assertSame(
            [
                'POST /api/lk/handle/{gateway}' => ['csrf', 'maintenance'],
                'POST /api/payments/{gateway}/webhook' => ['csrf', 'maintenance'],
                'GET /api/payments/{gateway}/webhook' => ['csrf', 'maintenance'],
                'GET /api/lk/handle/{gateway}' => ['csrf', 'maintenance'],
            ],
            $routes,
        );
    }

    public function test_get_for_a_legacy_driver_is_405_and_never_reaches_the_driver(): void
    {
        $processor = new RecordingProcessor();
        $controller = $this->makeController($processor, new ArrayObject());

        $response = $controller->webhook(
            FluteRequest::create('/api/lk/handle/examplegateway', 'GET'),
            'examplegateway',
        );

        self::assertSame(405, $response->getStatusCode());
        self::assertSame([], $processor->handled);
    }

    public function test_legacy_driver_on_the_new_address_keeps_its_fixed_answers(): void
    {
        $processor = new RecordingProcessor();
        $throttled = new ArrayObject();
        $controller = $this->makeController($processor, $throttled);

        $ok = $controller->webhook($this->post(), 'examplegateway');
        self::assertSame(200, $ok->getStatusCode());
        self::assertSame('{"success":"OK"}', $ok->getContent());
        self::assertSame(['examplegateway'], $processor->handled);

        $processor->throw = new InvoiceAlreadyPaidException('Invoice is already paid');
        self::assertSame(200, $controller->webhook($this->post(), 'examplegateway')->getStatusCode());
        self::assertSame([], $throttled->getArrayCopy(), 'a duplicate is not an invalid attempt');

        $processor->throw = new PaymentException('Signature mismatch');
        $failed = $controller->webhook($this->post(), 'examplegateway');
        self::assertSame(403, $failed->getStatusCode());
        self::assertSame('some error', $failed->getContent());
        self::assertSame(['payments.webhook.invalid.examplegateway'], $throttled->getArrayCopy());

        $processor->throw = new RetryLater('database down');
        $retry = $controller->webhook($this->post(), 'examplegateway');
        self::assertSame(503, $retry->getStatusCode());
        self::assertSame(
            ['payments.webhook.invalid.examplegateway'],
            $throttled->getArrayCopy(),
            'our failure is no attempt',
        );
    }

    private function post(): FluteRequest
    {
        return FluteRequest::create('/api/payments/examplegateway/webhook', 'POST', ['MERCHANT_ORDER_ID' => '1']);
    }

    /** @param ArrayObject<int, string> $throttled */
    private function makeController(RecordingProcessor $processor, ArrayObject $throttled): PaymentsApiController
    {
        return new class($processor, $throttled) extends PaymentsApiController {
            public function __construct(
                private RecordingProcessor $processor,
                private ArrayObject $throttled,
            ) {
            }

            public function success($message = null, int $status = 200): JsonResponse
            {
                return new JsonResponse(['success' => $message], $status);
            }

            public function error(string|array $message, int|string $status = 403): Response
            {
                return new Response(is_array($message) ? json_encode($message) : $message, (int) $status);
            }

            protected function throttle(
                string $key,
                int $maxRequest = 5,
                int $perMinute = 60,
                int $burstiness = 5,
            ): void {
                $this->throttled[] = $key;
            }

            protected function legacyBridge(): LegacyDriverBridge
            {
                return new LegacyDriverBridge($this->processor);
            }
        };
    }
}

namespace Flute\Core\Modules\Payments\Controllers;

use Flute\Tests\Support\WebhookProcessorSpy;

if (!function_exists(__NAMESPACE__ . '\payments')) {
    /** Shared namespaced stand-ins: whichever test file loads first defines them. */
    function payments(): WebhookProcessorSpy
    {
        return new WebhookProcessorSpy();
    }

    function logs(): object
    {
        return new class() {
            public function __call(string $name, array $arguments): void
            {
            }
        };
    }

    function is_debug(): bool
    {
        return false;
    }
}
