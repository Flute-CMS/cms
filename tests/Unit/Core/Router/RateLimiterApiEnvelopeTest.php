<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Router;

use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\Api\RateLimitDouble;
use Flute\Tests\Support\Api\RateLimitRefusalMiddlewareDouble;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * API 429s are a published contract: the {data, meta, errors} envelope. Other routes keep the legacy refusal.
 */
final class RateLimiterApiEnvelopeTest extends FluteTestCase
{
    public function test_api_route_is_refused_with_the_error_envelope(): void
    {
        $middleware = new RateLimitRefusalMiddlewareDouble();

        $response = $middleware->refuse(FluteRequest::create('/api/v1/users'), new RateLimitDouble());

        self::assertInstanceOf(JsonResponse::class, $response);
        self::assertSame(429, $response->getStatusCode());
        self::assertSame(0, $middleware->legacyRefusals, 'An API route must not fall into the HTML refusal.');

        $body = json_decode((string) $response->getContent(), true);

        self::assertIsArray($body);
        self::assertSame(['data', 'meta', 'errors'], array_keys($body));
        self::assertNull($body['data']);
        self::assertSame('too_many_requests', $body['errors'][0]['code']);
    }

    public function test_api_refusal_carries_retry_after_and_rate_limit_headers(): void
    {
        $middleware = new RateLimitRefusalMiddlewareDouble();

        $response = $middleware->refuse(
            FluteRequest::create('/api/v1/users'),
            new RateLimitDouble(limit: 120, remaining: 0, retryInSeconds: 30),
        );

        self::assertSame('30', $response->headers->get('Retry-After'));
        self::assertSame('120', $response->headers->get('X-RateLimit-Limit'));
        self::assertSame('0', $response->headers->get('X-RateLimit-Remaining'));
        self::assertNotNull($response->headers->get('X-RateLimit-Reset'));
    }

    public function test_non_api_route_keeps_the_existing_refusal(): void
    {
        $middleware = new RateLimitRefusalMiddlewareDouble();

        $response = $middleware->refuse(FluteRequest::create('/login'), new RateLimitDouble());

        self::assertSame(1, $middleware->legacyRefusals);
        self::assertSame(429, $response->getStatusCode());
        self::assertNotInstanceOf(JsonResponse::class, $response);
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public static function pathProvider(): array
    {
        return [
            'versioned root' => ['/api/v1', true],
            'versioned resource' => ['/api/v1/users/7', true],
            'oauth token' => ['/oauth/token', true],
            'legacy api prefix' => ['/api/webhook/paypal', false],
            'lookalike path' => ['/api/v11/users', false],
            'html page' => ['/profile', false],
        ];
    }

    #[DataProvider('pathProvider')]
    public function test_api_surface_detection(string $path, bool $expected): void
    {
        $middleware = new RateLimitRefusalMiddlewareDouble();

        self::assertSame($expected, $middleware->looksLikeApi(FluteRequest::create($path)));
    }
}
