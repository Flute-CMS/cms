<?php

declare(strict_types = 1);

namespace Flute\Core\Metrics;

/**
 * In-process metric registry: a dependency-light store other code can feed.
 * Kinds: counter (monotonic), gauge (set an instant value), observe (summary: accumulates _sum and _count).
 *
 * Metric names and label keys are validated against the Prometheus identifier
 * grammar; invalid input is sanitised rather than thrown, so a bad caller can
 * never break a /metrics scrape. Label *values* are stored raw and escaped only
 * at render time ({@see PrometheusRenderer}).
 *
 * This object is per-request (a fresh instance per scrape); it is not a shared
 * cross-request aggregator. That keeps it lock-free and fail-soft, which is the
 * right trade-off for an endpoint that reports already-available signals.
 */
final class MetricRegistry implements MetricSink
{
    /**
     * @var array<string, array{help:string, type:string, samples:list<array{labels:array<string,string>, value:float, suffix?:string}>}>
     */
    private array $families = [];

    public function counter(string $name, float $delta = 1.0, array $labels = [], string $help = ''): void
    {
        if ($delta < 0) {
            // Counters are monotonic; ignore negative deltas (fail-soft).
            return;
        }

        $this->accumulate(self::sanitizeName($name), 'counter', $help, $delta, $labels);
    }

    public function gauge(string $name, float $value, array $labels = [], string $help = ''): void
    {
        $this->setSample(self::sanitizeName($name), 'gauge', $help, $value, $labels);
    }

    /**
     * Summary observation: one `summary` family whose samples are <name>_sum (total) and
     * <name>_count (number of observations), the minimal Prometheus summary representation.
     */
    public function observe(string $name, float $value, array $labels = [], string $help = ''): void
    {
        $base = self::sanitizeName($name);
        $this->accumulate($base, 'summary', $help, $value, $labels, '_sum');
        $this->accumulate($base, 'summary', $help, 1.0, $labels, '_count');
    }

    /**
     * @return array<string, array{help:string, type:string, samples:list<array{labels:array<string,string>, value:float, suffix?:string}>}>
     */
    public function families(): array
    {
        return $this->families;
    }

    /**
     * @param array<string, mixed> $labels
     */
    private function accumulate(
        string $name,
        string $type,
        string $help,
        float $delta,
        array $labels,
        string $suffix = '',
    ): void {
        $labels = self::sanitizeLabels($labels);
        $this->ensureFamily($name, $type, $help);

        foreach ($this->families[$name]['samples'] as $i => $sample) {
            if ($sample['labels'] === $labels && ( $sample['suffix'] ?? '' ) === $suffix) {
                $this->families[$name]['samples'][$i]['value'] += $delta;

                return;
            }
        }

        $this->families[$name]['samples'][] = $suffix === ''
            ? ['labels' => $labels, 'value' => $delta]
            : ['labels' => $labels, 'value' => $delta, 'suffix' => $suffix];
    }

    /**
     * @param array<string, mixed> $labels
     */
    private function setSample(string $name, string $type, string $help, float $value, array $labels): void
    {
        $labels = self::sanitizeLabels($labels);
        $this->ensureFamily($name, $type, $help);

        foreach ($this->families[$name]['samples'] as $i => $sample) {
            if ($sample['labels'] === $labels) {
                $this->families[$name]['samples'][$i]['value'] = $value;

                return;
            }
        }

        $this->families[$name]['samples'][] = ['labels' => $labels, 'value' => $value];
    }

    private function ensureFamily(string $name, string $type, string $help): void
    {
        if (!isset($this->families[$name])) {
            $this->families[$name] = ['help' => $help, 'type' => $type, 'samples' => []];

            return;
        }

        // First non-empty HELP wins; later registrations may omit it.
        if ($help !== '' && $this->families[$name]['help'] === '') {
            $this->families[$name]['help'] = $help;
        }
    }

    /**
     * Coerce an arbitrary string into a valid Prometheus metric name
     * ([a-zA-Z_:][a-zA-Z0-9_:]*). Empty/invalid input falls back to a stable
     * placeholder so a sample is never silently dropped.
     */
    private static function sanitizeName(string $name): string
    {
        $clean = preg_replace('/[^a-zA-Z0-9_:]/', '_', $name) ?? '';

        if ($clean === '' || preg_match('/^[a-zA-Z_:]/', $clean) !== 1) {
            $clean = '_' . $clean;
        }

        return $clean;
    }

    /**
     * @param array<string, mixed> $labels
     * @return array<string, string>
     */
    private static function sanitizeLabels(array $labels): array
    {
        $clean = [];

        foreach ($labels as $key => $value) {
            $key = (string) $key;
            $key = preg_replace('/[^a-zA-Z0-9_]/', '_', $key) ?? '';

            if ($key === '' || preg_match('/^[a-zA-Z_]/', $key) !== 1) {
                $key = '_' . $key;
            }

            $clean[$key] = self::stringifyLabelValue($value);
        }

        // Deterministic label order so identical label-sets always render and
        // compare equal regardless of insertion order.
        ksort($clean, SORT_STRING);

        return $clean;
    }

    private static function stringifyLabelValue(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if ($value === null) {
            return '';
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        return '';
    }
}
