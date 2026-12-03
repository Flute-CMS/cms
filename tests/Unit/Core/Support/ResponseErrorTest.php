<?php

declare(strict_types = 1);

namespace Flute\Core\Support {
    if (!function_exists(__NAMESPACE__ . '\\app')) {
        function app(mixed $id = null): mixed
        {
            // Process-global stub: fall back to a request-shaped object, not null, so unrelated tests do not crash.
            if ($id === FluteRequest::class) {
                return (
                    \Flute\Tests\Unit\Core\Support\Fixtures\TestableResponse::$request
                    ?? new class() {
                        public function expectsJson(): bool
                        {
                            return true;
                        }

                        public function isAjax(): bool
                        {
                            return true;
                        }
                    }
                );
            }

            return null;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\is_debug')) {
        function is_debug(): bool
        {
            return true;
        }
    }
}

namespace Flute\Tests\Unit\Core\Support {
    use Flute\Core\Support\FluteRequest;
    use Flute\Core\Template\Template;
    use Flute\Tests\Support\FluteTestCase;
    use Flute\Tests\Unit\Core\Support\Fixtures\TestableResponse;

    final class ResponseErrorTest extends FluteTestCase
    {
        protected function tearDown(): void
        {
            TestableResponse::$request = null;
        }

        public function test_manual_500_json_error_does_not_render_debug_exception_page(): void
        {
            TestableResponse::$request = FluteRequest::create('/manual-error', 'GET', server: [
                'HTTP_ACCEPT' => 'application/json',
            ]);
            $responseFactory = new TestableResponse($this->createStub(Template::class));

            $response = $responseFactory->error(500, 'Manual failure', false);

            self::assertSame(500, $response->getStatusCode());
            self::assertFalse($response->headers->has('X-Flute-Debug-Exception'));
            self::assertStringNotContainsString('id="flute-exception"', (string) $response->getContent());
            self::assertSame(['error' => 'Manual failure'], json_decode((string) $response->getContent(), true));
        }
    }
}
