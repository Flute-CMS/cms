<?php

declare(strict_types = 1);

namespace Flute\Core\Services {
    use Psr\Log\NullLogger;

    if (!function_exists(__NAMESPACE__ . '\\logs')) {
        function logs(string $channel = 'flute'): NullLogger
        {
            return new NullLogger();
        }
    }
}

namespace Flute\Tests\Unit\Core\Services {
    use Flute\Core\Services\LockFreeFileSessionHandler;
    use Flute\Core\Services\SessionHandlerResolver;
    use Flute\Tests\Support\FluteTestCase;
    use PHPUnit\Framework\Attributes\DataProvider;
    use RuntimeException;
    use SessionHandlerInterface;
    use Symfony\Component\HttpFoundation\Session\Storage\Handler\NullSessionHandler;

    final class SessionHandlerResolverTest extends FluteTestCase
    {
        /** @return iterable<string, array{string, string, mixed, bool, string}> */
        public static function cases(): iterable
        {
            // wanted, cache driver, cache client, server answers, expected driver
            yield 'shared hosting: nothing configured' => ['auto', 'file', null, true, 'file'];
            yield 'auto follows a reachable redis cache' => ['auto', 'redis', 'redis://h:6379', true, 'redis'];
            yield 'auto follows a reachable memcached cache' => [
                'auto',
                'memcached',
                'memcached://h',
                true,
                'memcached',
            ];
            yield 'auto: redis down degrades to files' => ['auto', 'redis', 'redis://h:6379', false, 'file'];
            yield 'config says redis but no client' => ['redis', 'file', null, true, 'file'];
            yield 'config says redis, cache is files, client set' => ['redis', 'file', 'redis://h', true, 'redis'];
            yield 'legacy native value means files' => ['native', 'redis', 'redis://h', true, 'file'];
        }

        #[DataProvider('cases')]
        public function test_picks_the_storage_that_actually_works(
            string $wanted,
            string $cacheDriver,
            mixed $client,
            bool $reachable,
            string $expected,
        ): void {
            [$driver, $handler] = SessionHandlerResolver::resolve(
                $wanted,
                $cacheDriver,
                $client,
                'flute_sess:',
                sys_get_temp_dir(),
                static fn(): SessionHandlerInterface => $reachable
                    ? new NullSessionHandler()
                    : throw new RuntimeException('connection refused'),
            );

            self::assertSame($expected, $driver);
            self::assertSame(
                $expected === 'file' ? LockFreeFileSessionHandler::class : NullSessionHandler::class,
                $handler::class,
            );
        }
    }
}
