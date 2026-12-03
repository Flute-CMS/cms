<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Metrics;

use Flute\Core\Metrics\MetricRegistry;
use Flute\Core\Metrics\PrometheusRenderer;
use Flute\Tests\Support\FluteTestCase;

final class PrometheusRendererTest extends FluteTestCase
{
    public function test_renders_help_type_and_sample_lines(): void
    {
        $registry = new MetricRegistry();
        $registry->gauge('flute_queue_pending_jobs', 3, [], 'Pending jobs.');

        $out = ( new PrometheusRenderer() )->render($registry);

        self::assertStringContainsString('# HELP flute_queue_pending_jobs Pending jobs.', $out);
        self::assertStringContainsString('# TYPE flute_queue_pending_jobs gauge', $out);
        self::assertStringContainsString("flute_queue_pending_jobs 3\n", $out);
    }

    public function test_counter_type_emitted(): void
    {
        $registry = new MetricRegistry();
        $registry->counter('hits_total', 2, [], 'Hits.');

        $out = ( new PrometheusRenderer() )->render($registry);

        self::assertStringContainsString('# TYPE hits_total counter', $out);
        self::assertStringContainsString("hits_total 2\n", $out);
    }

    public function test_labels_rendered_and_escaped(): void
    {
        $registry = new MetricRegistry();
        $registry->gauge('info', 1, ['version' => 'v1.0 "edge"\\beta', 'php' => '8.2']);

        $out = ( new PrometheusRenderer() )->render($registry);

        // backslash -> \\, double quote -> \", deterministic label order (php, version)
        self::assertStringContainsString('info{php="8.2",version="v1.0 \\"edge\\"\\\\beta"} 1', $out);
    }

    public function test_help_escapes_newline_and_backslash(): void
    {
        $registry = new MetricRegistry();
        $registry->gauge('g', 1, [], "line1\nline2\\x");

        $out = ( new PrometheusRenderer() )->render($registry);

        self::assertStringContainsString('# HELP g line1\\nline2\\\\x', $out);
    }

    public function test_output_is_deterministic_and_family_sorted(): void
    {
        $build = static function (): MetricRegistry {
            $r = new MetricRegistry();
            $r->gauge('zzz', 1);
            $r->gauge('aaa', 2);
            $r->counter('mmm', 3);

            return $r;
        };

        $renderer = new PrometheusRenderer();
        $first = $renderer->render($build());
        $second = $renderer->render($build());

        self::assertSame($first, $second);

        self::assertStringContainsString('# HELP aaa', $first);
        self::assertLessThan(strpos($first, 'mmm'), strpos($first, 'aaa'));
        self::assertLessThan(strpos($first, 'zzz'), strpos($first, 'mmm'));
    }

    public function test_float_values_trimmed(): void
    {
        $registry = new MetricRegistry();
        $registry->gauge('ratio', 0.5);

        $out = ( new PrometheusRenderer() )->render($registry);

        self::assertStringContainsString("ratio 0.5\n", $out);
    }

    public function test_special_values_inf_and_nan(): void
    {
        $registry = new MetricRegistry();
        $registry->gauge('pos_inf', INF);
        $registry->gauge('neg_inf', -INF);
        $registry->gauge('nan_val', NAN);

        $out = ( new PrometheusRenderer() )->render($registry);

        self::assertStringContainsString("pos_inf +Inf\n", $out);
        self::assertStringContainsString("neg_inf -Inf\n", $out);
        self::assertStringContainsString("nan_val NaN\n", $out);
    }

    public function test_empty_registry_renders_empty_string(): void
    {
        self::assertSame('', ( new PrometheusRenderer() )->render(new MetricRegistry()));
    }

    public function test_body_ends_with_newline(): void
    {
        $registry = new MetricRegistry();
        $registry->gauge('g', 1);

        $out = ( new PrometheusRenderer() )->render($registry);

        self::assertStringEndsWith("\n", $out);
    }
}
