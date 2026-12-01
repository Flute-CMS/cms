<?php

declare(strict_types = 1);

namespace Flute\Core\SystemHealth {
    function cache(): object
    {
        return $GLOBALS['system_health_cache'];
    }

    function app(string $class): object
    {
        return new $class();
    }

    final class RunnableHealthMigration
    {
        public function run(): void
        {
            $GLOBALS['system_health_runs'][] = self::class;
        }
    }

    final class NonRunnableHealthMigration
    {
    }
}

namespace Flute\Tests\Unit\Core\SystemHealth {
    use Flute\Core\SystemHealth\NonRunnableHealthMigration;
    use Flute\Core\SystemHealth\RunnableHealthMigration;
    use Flute\Core\SystemHealth\SystemHealthCheck;
    use Flute\Tests\Support\FluteTestCase;

    final class SystemHealthCheckTest extends FluteTestCase
    {
        protected function setUp(): void
        {
            $GLOBALS['system_health_cache'] = new SystemHealthArrayCache();
            $GLOBALS['system_health_runs'] = [];
        }

        private const CURRENT_VERSION = 10;

        public function test_run_executes_instance_checks_and_updates_version_cache(): void
        {
            ( new TestableSystemHealthCheck() )->run();

            self::assertSame([RunnableHealthMigration::class], $GLOBALS['system_health_runs']);
            self::assertSame(
                self::CURRENT_VERSION,
                $GLOBALS['system_health_cache']->values['flute.system_health'] ?? null,
            );
            self::assertSame(3600, $GLOBALS['system_health_cache']->ttls['flute.system_health'] ?? null);
        }

        public function test_cached_current_version_skips_checks_unless_forced(): void
        {
            $GLOBALS['system_health_cache']->values['flute.system_health'] = self::CURRENT_VERSION;

            ( new TestableSystemHealthCheck() )->run();
            self::assertSame([], $GLOBALS['system_health_runs']);

            ( new TestableSystemHealthCheck() )->run(true);
            self::assertSame([RunnableHealthMigration::class], $GLOBALS['system_health_runs']);
        }

        public function test_cache_backend_failure_does_not_block_health_checks(): void
        {
            $GLOBALS['system_health_cache'] = new FailingSystemHealthCache();

            ( new TestableSystemHealthCheck() )->run();

            self::assertSame([RunnableHealthMigration::class], $GLOBALS['system_health_runs']);
        }
    }

    final class TestableSystemHealthCheck extends SystemHealthCheck
    {
        protected array $systemServices = [
            RunnableHealthMigration::class,
            NonRunnableHealthMigration::class,
        ];
    }

    final class SystemHealthArrayCache
    {
        public array $values = [];
        public array $ttls = [];

        public function get(string $key): mixed
        {
            return $this->values[$key] ?? null;
        }

        public function set(string $key, mixed $value, int $ttl): void
        {
            $this->values[$key] = $value;
            $this->ttls[$key] = $ttl;
        }
    }

    final class FailingSystemHealthCache
    {
        public function get(string $key): mixed
        {
            throw new \RuntimeException('cache unavailable');
        }

        public function set(string $key, mixed $value, int $ttl): void
        {
            throw new \RuntimeException('cache unavailable');
        }
    }
}
