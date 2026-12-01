<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Router;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Router\Middlewares\PrefetchReadOnlyMiddleware;
use Flute\Core\Support\FluteRequest;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

final class PrefetchReadOnlyMiddlewareTest extends TestCase
{
    public function test_a_prefetch_runs_inside_a_transaction_that_is_rolled_back(): void
    {
        $calls = [];
        $db = $this->database($calls);

        $response = ( new PrefetchReadOnlyMiddleware($db) )->handle(
            $this->request(['HTTP_X_FLUTE_PREFETCH' => 'true']),
            static function () use (&$calls): Response {
                $calls[] = 'render';

                return new Response('page');
            },
        );

        self::assertSame('page', $response->getContent());
        self::assertSame(['begin', 'render', 'rollback'], $calls);
    }

    public function test_the_rollback_happens_when_the_render_fails(): void
    {
        $calls = [];
        $db = $this->database($calls);

        $thrown = null;
        try {
            ( new PrefetchReadOnlyMiddleware($db) )->handle(
                $this->request(['HTTP_X_FLUTE_PREFETCH' => 'true']),
                static fn(): Response => throw new RuntimeException('render failed'),
            );
        } catch (RuntimeException $e) {
            $thrown = $e;
        }

        self::assertNotNull($thrown, 'The failure must reach the caller.');
        self::assertSame(['begin', 'rollback'], $calls);
    }

    public function test_a_real_visit_and_a_prefetched_post_write_as_usual(): void
    {
        $calls = [];
        $db = $this->database($calls);
        $next = static fn(): Response => new Response('ok');

        ( new PrefetchReadOnlyMiddleware($db) )->handle($this->request(['HTTP_HX_REQUEST' => 'true']), $next);
        ( new PrefetchReadOnlyMiddleware($db) )->handle($this->request([
            'HTTP_X_FLUTE_PREFETCH' => 'true',
        ], 'POST'), $next);

        self::assertSame([], $calls);
    }

    /** @param list<string> $calls */
    private function database(array &$calls): DatabaseInterface
    {
        $db = $this->createMock(DatabaseInterface::class);
        $db->method('begin')->willReturnCallback(static function () use (&$calls): bool {
            $calls[] = 'begin';

            return true;
        });
        $db->method('rollback')->willReturnCallback(static function () use (&$calls): bool {
            $calls[] = 'rollback';

            return true;
        });
        $db->expects(self::never())->method('commit');

        return $db;
    }

    /** @param array<string, string> $server */
    private function request(array $server, string $method = 'GET'): FluteRequest
    {
        return FluteRequest::create('/news/1', $method, [], [], [], $server);
    }
}
