<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Http\Controllers {
    // Shadow the logger ApiController reaches for on the unhandled-Throwable
    // path, so the unit suite never needs a booted logging layer.
    if (!function_exists(__NAMESPACE__ . '\\logs')) {
        function logs(): object
        {
            return new class {
                /** @param array<string, mixed> $context */
                public function error(string $message, array $context = []): void
                {
                }
            };
        }
    }
}

namespace Flute\Tests\Unit\Core\Api {
    use Flute\Core\Api\Envelope\ApiResponse;
    use Flute\Core\Api\Exceptions\ApiException;
    use Flute\Tests\Support\Api\ApiContractControllerDouble;
    use Flute\Tests\Support\FluteTestCase;
    use Symfony\Component\HttpFoundation\JsonResponse;

    /**
     * Every `/api/v1` handler runs inside ApiController::respond(); these pin
     * what a caller sees for the three outcomes it can produce.
     */
    final class ApiControllerRespondTest extends FluteTestCase
    {
        public function test_plain_return_value_is_wrapped_in_the_envelope(): void
        {
            $response = $this->respondWith(static fn(): array => ['id' => 1]);

            self::assertInstanceOf(JsonResponse::class, $response);
            self::assertSame(200, $response->getStatusCode());
            self::assertSame(['data' => ['id' => 1], 'meta' => [], 'errors' => []], $this->decode($response));
        }

        public function test_api_response_status_and_meta_are_preserved(): void
        {
            $response = $this->respondWith(static fn(): ApiResponse => ApiResponse::ok([['id' => 1]], [
                'page' => 1,
                'per_page' => 25,
                'total' => 1,
            ]));

            self::assertSame(200, $response->getStatusCode());
            self::assertSame(['page' => 1, 'per_page' => 25, 'total' => 1], $this->decode($response)['meta']);
        }

        public function test_api_exception_becomes_the_error_envelope_with_its_status(): void
        {
            $response = $this->respondWith(static fn() => throw ApiException::unknownResource('nope'));

            self::assertSame(404, $response->getStatusCode());

            $body = $this->decode($response);

            self::assertNull($body['data']);
            self::assertSame('unknown_resource', $body['errors'][0]['code']);
        }

        public function test_unhandled_throwable_becomes_a_server_error_without_leaking_the_message(): void
        {
            $response = $this->respondWith(static fn() => throw new \RuntimeException('SELECT * FROM users -- secret'));

            self::assertSame(500, $response->getStatusCode());

            $body = $this->decode($response);

            self::assertSame('server_error', $body['errors'][0]['code']);
            self::assertSame('Internal error.', $body['errors'][0]['message']);
            self::assertStringNotContainsString('SELECT', (string) $response->getContent());
        }

        public function test_an_array_where_a_scalar_is_read_is_a_bad_request(): void
        {
            $query = new \Symfony\Component\HttpFoundation\InputBag(['limit' => ['1']]);
            $response = $this->respondWith(static fn() => $query->get('limit'));

            self::assertSame(400, $response->getStatusCode());
            self::assertSame('bad_request', $this->decode($response)['errors'][0]['code']);
        }

        private function respondWith(callable $handler): JsonResponse
        {
            return ( new ApiContractControllerDouble() )->run($handler);
        }

        /** @return array<string, mixed> */
        private function decode(JsonResponse $response): array
        {
            $decoded = json_decode((string) $response->getContent(), true);

            self::assertIsArray($decoded);

            return $decoded;
        }
    }
}
