<?php

declare(strict_types = 1);

namespace Flute\Core\Metrics\Contracts;

use Flute\Core\Metrics\MetricSink;

/**
 * A module's own gauges and counters, written at scrape time. Keep it to what is
 * in memory or one light query: it runs on every `GET /metrics`.
 */
interface MetricsContributor
{
    public function collect(MetricSink $sink): void;
}
