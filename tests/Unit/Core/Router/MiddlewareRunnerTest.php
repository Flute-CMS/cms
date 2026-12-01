<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Router;

use Flute\Core\Router\MiddlewareRunner;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\HttpFoundation\Response;

final class MiddlewareRunnerTest extends FluteTestCase
{
    public function test_middleware_pipeline_runs_in_order_and_reaches_destination(): void
    {
        $events = [];
        $request = new FluteRequest();

        $runner = new MiddlewareRunner(
            [
                static function (FluteRequest $request, callable $next) use (&$events): Response {
                    $events[] = 'first-before';
                    $response = $next($request);
                    $events[] = 'first-after';

                    return $response;
                },
                static function (FluteRequest $request, callable $next) use (&$events): Response {
                    $events[] = 'second-before';
                    $response = $next($request);
                    $events[] = 'second-after';

                    return $response;
                },
            ],
            $request,
            static function () use (&$events): Response {
                $events[] = 'destination';

                return new Response('ok', 201);
            },
        );

        $response = $runner->run();

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('ok', $response->getContent());
        self::assertSame(
            [
                'first-before',
                'second-before',
                'destination',
                'second-after',
                'first-after',
            ],
            $events,
        );
    }

    public function test_middleware_can_short_circuit_pipeline(): void
    {
        $events = [];

        $runner = new MiddlewareRunner(
            [
                static fn(): Response => new Response('blocked', 403),
                static function () use (&$events): Response {
                    $events[] = 'should-not-run';

                    return new Response();
                },
            ],
            new FluteRequest(),
            static function () use (&$events): Response {
                $events[] = 'destination';

                return new Response('ok');
            },
        );

        $response = $runner->run();

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('blocked', $response->getContent());
        self::assertSame([], $events);
    }
}
