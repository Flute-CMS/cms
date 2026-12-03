<?php

declare(strict_types = 1);

namespace Flute\Core\Http {
    if (!function_exists(__NAMESPACE__ . '\\is_debug')) {
        function is_debug(): bool
        {
            return true;
        }
    }
}

namespace Flute\Tests\Unit\Core\Http {
    use Flute\Core\Debug\Exception\FluteExceptionPageRenderer;
    use Flute\Core\Http\ContentNegotiator;
    use Flute\Core\Http\DebugExceptionRenderer;
    use Flute\Core\Http\ExceptionHandler;
    use Flute\Core\Support\FluteRequest;
    use PHPUnit\Framework\TestCase;
    use RuntimeException;

    final class ExceptionHandlerDebugTest extends TestCase
    {
        public function test_htmx_request_receives_debug_html_with_retarget_headers(): void
        {
            $request = FluteRequest::create('/profile/edit', 'POST', server: [
                'HTTP_HX_REQUEST' => 'true',
                'HTTP_HX_TARGET' => 'profile-form',
                'HTTP_ACCEPT' => 'text/html, */*;q=0.9',
            ]);

            $response = $this->handler($request)->render(new RuntimeException('HTMX boom'));

            self::assertSame(500, $response->getStatusCode());
            self::assertStringContainsString('HTMX boom', (string) $response->getContent());
            self::assertStringContainsString('id="flute-exception"', (string) $response->getContent());
            self::assertStringContainsString('fx-tok-', (string) $response->getContent());
            self::assertStringContainsString('const boot =', (string) $response->getContent());
            self::assertNull($response->headers->get('HX-Retarget'));
            self::assertSame('none', $response->headers->get('HX-Reswap'));
            self::assertSame('1', $response->headers->get('X-Flute-Debug-Exception'));
        }

        public function test_ajax_wire_request_receives_debug_html(): void
        {
            $request = FluteRequest::create('/wire', 'POST', server: [
                'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
                'HTTP_ACCEPT' => 'text/html, */*;q=0.9',
            ]);

            $response = $this->handler($request)->render(new RuntimeException('Wire boom'));

            self::assertSame(500, $response->getStatusCode());
            self::assertStringContainsString('Wire boom', (string) $response->getContent());
            self::assertSame('1', $response->headers->get('X-Flute-Debug-Exception'));
            self::assertStringContainsString('text/html', (string) $response->headers->get('Content-Type'));
        }

        public function test_json_api_request_receives_debug_envelope_with_html(): void
        {
            $request = FluteRequest::create('/api/v1/items', 'GET', server: [
                'HTTP_ACCEPT' => 'application/json',
            ]);

            $response = $this->handler($request)->render(new RuntimeException('API boom'));

            self::assertSame(500, $response->getStatusCode());

            $payload = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

            self::assertNull($payload['data']);
            self::assertSame('API boom', $payload['error']['message']);
            self::assertStringContainsString('API boom', (string) $payload['debug']['html']);
            self::assertSame(RuntimeException::class, $payload['debug']['class']);
        }

        public function test_full_page_request_receives_debug_html(): void
        {
            $request = FluteRequest::create('/profile', 'GET');

            $response = $this->handler($request)->render(new RuntimeException('Page boom'));

            self::assertSame(500, $response->getStatusCode());
            self::assertStringContainsString('Page boom', (string) $response->getContent());
            self::assertStringContainsString('id="flute-exception"', (string) $response->getContent());
            self::assertSame('1', $response->headers->get('X-Flute-Debug-Exception'));
        }

        public function test_http_exception_500_receives_debug_page_instead_of_themed_error(): void
        {
            $request = FluteRequest::create('/profile', 'GET');
            $exception = new \Symfony\Component\HttpKernel\Exception\HttpException(
                500,
                'Warning: Undefined property: Example::$mod',
            );

            $response = $this->handler($request)->render($exception);

            self::assertSame(500, $response->getStatusCode());
            self::assertStringContainsString('id="flute-exception"', (string) $response->getContent());
            self::assertStringContainsString('Undefined property', (string) $response->getContent());
        }

        private function handler(FluteRequest $request): ExceptionHandler
        {
            return new ExceptionHandler(
                new ContentNegotiator($request),
                $request,
                new DebugExceptionRenderer(new FluteExceptionPageRenderer()),
            );
        }
    }
}
