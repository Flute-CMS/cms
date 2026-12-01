<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Metrics;

use Flute\Core\Metrics\MetricRegistry;
use Flute\Tests\Support\FluteTestCase;

final class MetricRegistryTest extends FluteTestCase
{
    private function sample(MetricRegistry $registry, string $name, array $labels = []): ?float
    {
        ksort($labels, SORT_STRING);
        $family = $registry->families()[$name] ?? null;
        if ($family === null) {
            return null;
        }

        foreach ($family['samples'] as $s) {
            if ($s['labels'] === $labels) {
                return $s['value'];
            }
        }

        return null;
    }

    public function test_counter_accumulates_for_same_label_set(): void
    {
        $registry = new MetricRegistry();
        $registry->counter('http_requests_total', 1, ['route' => 'home']);
        $registry->counter('http_requests_total', 2, ['route' => 'home']);
        $registry->counter('http_requests_total', 5, ['route' => 'about']);

        self::assertSame(3.0, $this->sample($registry, 'http_requests_total', ['route' => 'home']));
        self::assertSame(5.0, $this->sample($registry, 'http_requests_total', ['route' => 'about']));
    }

    public function test_counter_ignores_negative_delta(): void
    {
        $registry = new MetricRegistry();
        $registry->counter('jobs_total', 4);
        $registry->counter('jobs_total', -10);

        self::assertSame(4.0, $this->sample($registry, 'jobs_total'));
    }

    public function test_gauge_overwrites_value(): void
    {
        $registry = new MetricRegistry();
        $registry->gauge('queue_depth', 7);
        $registry->gauge('queue_depth', 2);

        self::assertSame(2.0, $this->sample($registry, 'queue_depth'));
    }

    public function test_observe_feeds_sum_and_count(): void
    {
        $registry = new MetricRegistry();
        $registry->observe('render_seconds', 0.2);
        $registry->observe('render_seconds', 0.3);

        self::assertSame(
            "# HELP render_seconds \n# TYPE render_seconds summary\nrender_seconds_sum 0.5\nrender_seconds_count 2\n",
            ( new \Flute\Core\Metrics\PrometheusRenderer() )->render($registry),
        );
    }

    public function test_label_order_does_not_create_distinct_series(): void
    {
        $registry = new MetricRegistry();
        $registry->counter('c', 1, ['a' => '1', 'b' => '2']);
        $registry->counter('c', 1, ['b' => '2', 'a' => '1']);

        self::assertSame(2.0, $this->sample($registry, 'c', ['a' => '1', 'b' => '2']));
    }

    public function test_invalid_metric_name_is_sanitised(): void
    {
        $registry = new MetricRegistry();
        $registry->gauge('weird name.with-chars', 1);

        self::assertArrayHasKey('weird_name_with_chars', $registry->families());
    }

    public function test_metric_name_starting_with_digit_is_prefixed(): void
    {
        $registry = new MetricRegistry();
        $registry->gauge('5xx', 1);

        self::assertArrayHasKey('_5xx', $registry->families());
    }
}
