<?php

declare(strict_types = 1);

namespace Flute\Core\Router\Middlewares {
    if (!function_exists(__NAMESPACE__ . '\\logs')) {
        function logs(): object
        {
            return new class {
                public function warning(string $message, array $context = []): void
                {
                }

                public function error(string $message, array $context = []): void
                {
                }
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\cache')) {
        function cache(): object
        {
            return new class {
                public function callback(string $key, callable $callback, int $ttl = 0): mixed
                {
                    return $callback();
                }
            };
        }
    }
}

namespace Flute\Tests\Unit\Core\Router {
    use Flute\Core\Router\Middlewares\BanCheckMiddleware;
    use Flute\Tests\Support\FluteTestCase;

    final class BanCheckMiddlewareTest extends FluteTestCase
    {
        public function test_ip_block_lookup_failure_fails_open(): void
        {
            $middleware = new ThrowingLookupBanCheckMiddleware();

            self::assertSame(
                ['blocked' => false, 'reason' => null, 'until' => null],
                $middleware->resolve('203.0.113.7'),
            );
        }

        public function test_blocked_lookup_result_is_returned(): void
        {
            $middleware = new BlockedLookupBanCheckMiddleware();

            self::assertSame(['blocked' => true, 'reason' => 'test-reason'], $middleware->resolve('198.51.100.7'));
        }
    }

    final class ThrowingLookupBanCheckMiddleware extends BanCheckMiddleware
    {
        public function resolve(string $ip): array
        {
            return $this->resolveIpBlock($ip);
        }

        protected function lookupIpBlock(string $ipAddress): array
        {
            throw new \RuntimeException('database is down');
        }
    }

    final class BlockedLookupBanCheckMiddleware extends BanCheckMiddleware
    {
        public function resolve(string $ip): array
        {
            return $this->resolveIpBlock($ip);
        }

        protected function lookupIpBlock(string $ipAddress): array
        {
            return ['blocked' => true, 'reason' => 'test-reason'];
        }
    }
}
