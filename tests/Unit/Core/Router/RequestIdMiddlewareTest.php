<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Router;

use Flute\Core\Router\Middlewares\RequestIdMiddleware;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\HttpFoundation\Response;

final class RequestIdMiddlewareTest extends FluteTestCase
{
    public function test_valid_inbound_request_id_is_reused_on_attribute_and_response_header(): void
    {
        $inbound = 'lb-7f3A.9_x-42';
        $request = self::requestWithHeader($inbound);

        $response = ( new RequestIdMiddleware() )->handle($request, self::passThrough());

        self::assertSame($inbound, $request->attributes->get(RequestIdMiddleware::ATTRIBUTE));
        self::assertSame($inbound, $response->headers->get(RequestIdMiddleware::HEADER));
    }

    public function test_missing_inbound_id_generates_sixteen_char_hex_id(): void
    {
        $request = new FluteRequest();

        $response = ( new RequestIdMiddleware() )->handle($request, self::passThrough());

        $generated = (string) $request->attributes->get(RequestIdMiddleware::ATTRIBUTE);

        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $generated);
        self::assertSame($generated, $response->headers->get(RequestIdMiddleware::HEADER));
    }

    public function test_inbound_id_longer_than_64_chars_is_replaced_with_generated_id(): void
    {
        $tooLong = str_repeat('a', 65);
        $request = self::requestWithHeader($tooLong);

        ( new RequestIdMiddleware() )->handle($request, self::passThrough());

        $resolved = (string) $request->attributes->get(RequestIdMiddleware::ATTRIBUTE);

        self::assertNotSame($tooLong, $resolved);
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $resolved);
    }

    public function test_inbound_id_with_disallowed_characters_is_replaced_with_generated_id(): void
    {
        foreach (['evil id', "abc\nxyz", 'id;drop', 'идентификатор', 'a/b'] as $invalid) {
            $request = self::requestWithHeader($invalid);

            ( new RequestIdMiddleware() )->handle($request, self::passThrough());

            $resolved = (string) $request->attributes->get(RequestIdMiddleware::ATTRIBUTE);

            self::assertNotSame($invalid, $resolved, "Inbound id '{$invalid}' must be rejected.");
            self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $resolved);
        }
    }

    public function test_exactly_64_char_valid_inbound_id_is_accepted(): void
    {
        $boundary = str_repeat('A1.b_-', 10) . 'C2d3';
        self::assertSame(64, strlen($boundary));

        $request = self::requestWithHeader($boundary);

        $response = ( new RequestIdMiddleware() )->handle($request, self::passThrough());

        self::assertSame($boundary, $response->headers->get(RequestIdMiddleware::HEADER));
    }

    public function test_log_processor_stamps_the_current_request_id(): void
    {
        ( new RequestIdMiddleware() )->handle(self::requestWithHeader('req-42'), self::passThrough());

        $record = new \Monolog\LogRecord(new \DateTimeImmutable(), 'x', \Monolog\Level::Info, 'm');

        self::assertSame('req-42', RequestIdMiddleware::logProcessor()($record)->extra['request_id'] ?? null);
    }

    private static function requestWithHeader(string $value): FluteRequest
    {
        return new FluteRequest([], [], [], [], [], ['HTTP_X_REQUEST_ID' => $value]);
    }

    private static function passThrough(): \Closure
    {
        return static fn(): Response => new Response('next');
    }
}
