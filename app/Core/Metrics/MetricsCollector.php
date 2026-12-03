<?php

declare(strict_types = 1);

namespace Flute\Core\Metrics;

use Flute\Core\Metrics\Contracts\MetricsContributor;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;

/**
 * Gathers cheap, already-available operational signals into a {@see MetricRegistry}.
 *
 * Design rules:
 *   - FAIL-SOFT: every source is wrapped so a throwing dependency degrades to an
 *     "up = 0" / absent gauge rather than breaking the scrape. collect() never
 *     throws into the request.
 *   - CHEAP: only signals that are already in memory or a single light query
 *     (queue depth, outbox lag) — no load tests, no expensive scans.
 *   - INERT: the class is dormant until MetricsServiceProvider is registered.
 *
 * It also exposes the registry's counter()/gauge()/observe() so other code can
 * feed app-specific metrics through the shared collector singleton.
 */
final class MetricsCollector
{
    private readonly float $startedAt;

    public function __construct(
        private readonly MetricSink $registry = new MetricRegistry(),
        private readonly ?SurfaceRegistry $surfaces = null,
    ) {
        // Process start: prefer the real PHP request start time, fall back to now.
        $reqStart = $_SERVER['REQUEST_TIME_FLOAT'] ?? null;
        $this->startedAt = is_numeric($reqStart) ? (float) $reqStart : microtime(true);
    }

    public function registry(): MetricSink
    {
        return $this->registry;
    }

    public function counter(string $name, float $delta = 1.0, array $labels = [], string $help = ''): void
    {
        $this->safe(fn() => $this->registry->counter($name, $delta, $labels, $help));
    }

    public function gauge(string $name, float $value, array $labels = [], string $help = ''): void
    {
        $this->safe(fn() => $this->registry->gauge($name, $value, $labels, $help));
    }

    public function observe(string $name, float $value, array $labels = [], string $help = ''): void
    {
        $this->safe(fn() => $this->registry->observe($name, $value, $labels, $help));
    }

    /**
     * Populate the registry with the current snapshot of system signals and
     * return it ready for rendering. Each source is isolated: one failing source
     * does not prevent the others from being collected.
     */
    public function collect(): MetricSink
    {
        // Each source is additionally isolated at the call site so that a failure
        // anywhere in it — including the registry write, not just the data read —
        // can never escape collect() and 500 the scrape.
        $this->safe(fn() => $this->collectBuildInfo());
        $this->safe(fn() => $this->collectProcess());
        $this->safe(fn() => $this->collectCache());
        $this->safe(fn() => $this->collectQueueDepth());
        $this->safe(fn() => $this->collectOutboxLag());
        $this->safe(fn() => $this->collectContributors());

        return $this->registry;
    }

    private function collectBuildInfo(): void
    {
        $this->safe(function (): void {
            $version = function_exists('app') ? (string) app()->getVersion() : 'unknown';
            $this->registry->gauge(
                'flute_build_info',
                1,
                ['version' => $version, 'php' => PHP_VERSION],
                'Flute build information (always 1; the value is in the labels).',
            );
        });
    }

    private function collectProcess(): void
    {
        $this->safe(function (): void {
            $uptime = max(0.0, microtime(true) - $this->startedAt);
            $this->registry->gauge(
                'flute_process_uptime_seconds',
                $uptime,
                [],
                'Seconds since this PHP process/request started.',
            );
            $this->registry->gauge(
                'flute_process_memory_bytes',
                (float) memory_get_usage(true),
                [],
                'Resident memory allocated to this PHP process in bytes.',
            );
            $this->registry->gauge(
                'flute_process_memory_peak_bytes',
                (float) memory_get_peak_usage(true),
                [],
                'Peak memory allocated to this PHP process in bytes.',
            );
        });
    }

    private function collectCache(): void
    {
        $this->safe(function (): void {
            $driver = (string) config('cache.driver', 'unknown');
            $this->registry->gauge(
                'flute_cache_driver_info',
                1,
                ['driver' => $driver !== '' ? $driver : 'unknown'],
                'Configured cache driver (always 1; the driver is in the label).',
            );
        });
    }

    /**
     * Pending queue jobs = rows not yet reserved by a worker. Mirrors the source
     * used by HealthController::queueDepth(). Reports an "up" gauge so a failed
     * read is distinguishable from a genuinely empty queue.
     */
    private function collectQueueDepth(): void
    {
        $up = 0;
        $depth = null;

        $this->safe(static function () use (&$up, &$depth): void {
            $depth = db()->select()->from('queue_jobs')->where('reserved_at', null)->count();
            $up = 1;
        });

        $this->registry->gauge(
            'flute_queue_up',
            $up,
            [],
            'Whether the queue depth could be read this scrape (1) or not (0).',
        );

        if ($depth !== null) {
            $this->registry->gauge(
                'flute_queue_pending_jobs',
                (float) $depth,
                [],
                'Number of queued jobs not yet reserved by a worker.',
            );
        }
    }

    /**
     * Age (seconds) of the oldest undispatched outbox event. Absent when the
     * outbox is drained or unreadable. Mirrors HealthController::outboxLagSeconds().
     */
    private function collectOutboxLag(): void
    {
        $lag = null;

        $this->safe(static function () use (&$lag): void {
            $oldest = db()->select()->from('outbox_events')->where('dispatched_at', null)->min('created_at');

            if (!empty($oldest)) {
                $oldest = ( new \DateTimeImmutable((string) $oldest) )->getTimestamp();
                $lag = max(0, time() - $oldest);
            }
        });

        if ($lag !== null) {
            $this->registry->gauge(
                'flute_outbox_oldest_undispatched_age_seconds',
                (float) $lag,
                [],
                'Age in seconds of the oldest undispatched outbox event.',
            );
        }
    }

    private function collectContributors(): void
    {
        $contributors = $this->surfaces?->providersAs(SurfaceKeys::METRICS_CONTRIBUTOR, MetricsContributor::class)
        ?? [];

        foreach ($contributors as $contributor) {
            $this->safe(fn() => $contributor->collect($this->registry));
        }
    }

    /**
     * Run a source closure, swallowing any failure. A metrics scrape must never
     * surface a 500 because one signal was momentarily unavailable.
     */
    private function safe(callable $fn): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            if (function_exists('logs')) {
                try {
                    logs()->debug('MetricsCollector source failed: ' . $e->getMessage());
                } catch (\Throwable) {
                    // @mago-expect lint:no-empty-catch-clause
                }
            }
        }
    }
}
