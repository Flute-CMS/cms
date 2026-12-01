<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Metrics;

use Flute\Core\Metrics\Contracts\MetricsContributor;
use Flute\Core\Metrics\MetricRegistry;
use Flute\Core\Metrics\MetricsCollector;
use Flute\Core\Metrics\MetricSink;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\FluteTestCase;

final class MetricsCollectorTest extends FluteTestCase
{
    public function test_manual_counter_gauge_observe_feed_the_registry(): void
    {
        $registry = new MetricRegistry();
        $collector = new MetricsCollector($registry);

        $collector->counter('app_events_total', 2, ['kind' => 'login']);
        $collector->gauge('app_temp', 42);
        $collector->observe('app_latency_seconds', 0.1);

        self::assertSame($registry, $collector->registry());
        self::assertArrayHasKey('app_events_total', $registry->families());
        self::assertArrayHasKey('app_temp', $registry->families());
        self::assertSame('summary', $registry->families()['app_latency_seconds']['type'] ?? null);
    }

    public function test_collector_is_fail_soft_when_a_source_throws(): void
    {
        // Every sink method throws: the collector must swallow it, not propagate.
        $throwing = new class implements MetricSink {
            public function counter(string $name, float $delta = 1.0, array $labels = [], string $help = ''): void
            {
                throw new \RuntimeException('boom');
            }

            public function gauge(string $name, float $value, array $labels = [], string $help = ''): void
            {
                throw new \RuntimeException('boom');
            }

            public function observe(string $name, float $value, array $labels = [], string $help = ''): void
            {
                throw new \RuntimeException('boom');
            }

            public function families(): array
            {
                return [];
            }
        };

        $collector = new MetricsCollector($throwing);

        $collector->gauge('x', 1);

        $registry = $collector->collect();

        self::assertInstanceOf(MetricSink::class, $registry);
    }

    public function test_collect_returns_the_same_registry_instance(): void
    {
        $registry = new MetricRegistry();
        $collector = new MetricsCollector($registry);

        self::assertSame($registry, $collector->collect());
    }

    public function test_module_contributors_write_into_the_scrape_and_a_broken_one_is_skipped(): void
    {
        $surfaces = new SurfaceRegistry();
        $surfaces->add(
            SurfaceKeys::METRICS_CONTRIBUTOR,
            new class implements MetricsContributor {
                public function collect(MetricSink $sink): void
                {
                    throw new \RuntimeException('module down');
                }
            },
            1,
        );
        $surfaces->add(
            SurfaceKeys::METRICS_CONTRIBUTOR,
            new class implements MetricsContributor {
                public function collect(MetricSink $sink): void
                {
                    $sink->gauge('unit_demo_queue_depth', 7, ['queue' => 'intake'], 'Records waiting.');
                }
            },
            2,
        );
        $surfaces->add(SurfaceKeys::METRICS_CONTRIBUTOR, new \stdClass(), 3);

        $registry = new MetricRegistry();
        ( new MetricsCollector($registry, $surfaces) )->collect();

        $family = $registry->families()['unit_demo_queue_depth'] ?? null;
        self::assertNotNull($family, 'the contributor after the broken one still ran');
        self::assertSame(7.0, $family['samples'][0]['value']);
        self::assertSame(['queue' => 'intake'], $family['samples'][0]['labels']);
        self::assertArrayHasKey('flute_build_info', $registry->families(), 'the core signals are still there');
    }
}
