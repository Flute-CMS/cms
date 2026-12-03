<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments;

use Flute\Core\Modules\Payments\Controllers\PaymentsApiController;
use Flute\Core\Modules\Payments\Exceptions\InvoiceAlreadyPaidException;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Exceptions\RetryLater;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\WebhookProcessorSpy;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * A duplicate webhook must be acknowledged and never throttled: an error made providers retry and locked out other invoices.
 */
final class WebhookDuplicateHandlingTest extends FluteTestCase
{
    protected function tearDown(): void
    {
        WebhookProcessorSpy::$throw = null;

        parent::tearDown();
    }

    public function test_duplicate_webhook_is_acknowledged_and_not_throttled(): void
    {
        WebhookProcessorSpy::$throw = new InvoiceAlreadyPaidException('Invoice is already paid');

        $controller = $this->makeController();
        $response = $controller->handle($this->makeRequest(), 'examplegateway');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([], $controller->throttled, 'a provider retry is expected traffic, not an invalid attempt');
    }

    public function test_real_failure_still_counts_against_the_throttle(): void
    {
        WebhookProcessorSpy::$throw = new PaymentException('Signature mismatch');

        $controller = $this->makeController();
        $response = $controller->handle($this->makeRequest(), 'examplegateway');

        self::assertSame(403, $response->getStatusCode());
        self::assertSame(['payments.webhook.invalid.examplegateway'], $controller->throttled);
    }

    public function test_our_own_failure_asks_for_a_retry_and_is_not_throttled(): void
    {
        WebhookProcessorSpy::$throw = new RetryLater('database down');

        $controller = $this->makeController();
        $response = $controller->handle($this->makeRequest(), 'examplegateway');

        self::assertSame(503, $response->getStatusCode());
        self::assertSame([], $controller->throttled);
    }

    public function test_successful_webhook_is_acknowledged(): void
    {
        $controller = $this->makeController();
        $response = $controller->handle($this->makeRequest(), 'examplegateway');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([], $controller->throttled);
    }

    public function test_non_post_is_rejected(): void
    {
        $controller = $this->makeController();
        $response = $controller->handle(FluteRequest::create('/api/lk/handle/examplegateway', 'GET'), 'examplegateway');

        self::assertSame(405, $response->getStatusCode());
    }

    private function makeRequest(): FluteRequest
    {
        return FluteRequest::create('/api/lk/handle/examplegateway', 'POST', ['MERCHANT_ORDER_ID' => '123456789012']);
    }

    private function makeController(): ThrottleRecordingApiController
    {
        return new ThrottleRecordingApiController();
    }
}

final class ThrottleRecordingApiController extends PaymentsApiController
{
    /** @var list<string> */
    public array $throttled = [];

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
}

namespace Flute\Core\Modules\Payments\Controllers;

use Flute\Tests\Support\WebhookProcessorSpy;

if (!function_exists(__NAMESPACE__ . '\payments')) {
    /** Namespace-local stubs: these tests run without the application container. */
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
