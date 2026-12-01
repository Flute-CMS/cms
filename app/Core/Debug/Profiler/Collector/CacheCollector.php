<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Profiler\Collector;

use Flute\Core\Debug\Profiler\Contracts\AbstractDataCollector;
use Flute\Core\Debug\RuntimeMetrics;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cache panel: per-request hit, miss and write counts from RuntimeMetrics.
 * ponytail: per-call timing and per-key breakdown are NOT tracked in this stack —
 * the drivers are not wrapped in a TraceableAdapter, so there is no honest source
 * for either. They are reported as "not tracked" rather than faked. Add them by
 * wrapping the adapter in a traceable decorator, then feed the calls in here.
 */
final class CacheCollector extends AbstractDataCollector
{
    public function collect(Request $request, Response $response): void
    {
        $hits = class_exists(RuntimeMetrics::class) ? RuntimeMetrics::$cacheHits : 0;
        $misses = class_exists(RuntimeMetrics::class) ? RuntimeMetrics::$cacheMisses : 0;
        $writes = class_exists(RuntimeMetrics::class) ? RuntimeMetrics::$cacheWrites : 0;
        $reads = $hits + $misses;

        $this->setData([
            'hits' => $hits,
            'misses' => $misses,
            'writes' => $writes,
            'reads' => $reads,
            'calls' => $reads + $writes,
            'hit_rate' => $reads > 0 ? round(( $hits / $reads ) * 100, 1) : null,
            'driver' => (string) ( config('cache.driver', 'unknown') ?: 'unknown' ),
            // Honest unavailability — no traceable adapter in this FPM stack.
            'time_tracked' => false,
            'keys_tracked' => false,
        ]);
    }

    public function getName(): string
    {
        return 'cache';
    }

    public function getToolbarSegment(): ?string
    {
        $calls = $this->getInt('calls');
        $rate = $this->get('hit_rate');
        if ($calls <= 0) {
            return '0';
        }

        return $rate === null ? (string) $calls : sprintf('%d · %.0f%%', $calls, (float) $rate);
    }

    /** Warn (yellow) on a cold cache — reads happened but most of them missed. */
    public function getStatus(): string
    {
        $rate = $this->get('hit_rate');

        return $rate !== null && (float) $rate < 50.0 ? 'warning' : 'normal';
    }

    public function getIcon(): string
    {
        return (
            '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"'
            . ' stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">'
            . '<path stroke="none" d="M0 0h24v24H0z" fill="none"></path>'
            . '<path d="M12 4l-8 4l8 4l8 -4l-8 -4"></path>'
            . '<path d="M4 12l8 4l8 -4"></path>'
            . '<path d="M4 16l8 4l8 -4"></path></svg>'
        );
    }
}
