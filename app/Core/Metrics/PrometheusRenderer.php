<?php

declare(strict_types = 1);

namespace Flute\Core\Metrics;

/**
 * Renders a {@see MetricRegistry} into the Prometheus text exposition format
 * (version 0.0.4).
 *
 * The output is deterministic: metric families are emitted in alphabetical
 * order by name, and the samples inside each family in the order they were
 * registered. Every family is preceded by its `# HELP` and `# TYPE` lines.
 *
 * Pure: no I/O, no globals, no clock. Given the same registry it always
 * produces byte-identical output, which is what the unit tests assert.
 *
 * @see https://prometheus.io/docs/instrumenting/exposition_formats/
 */
final class PrometheusRenderer
{
    /**
     * Content-Type required by Prometheus scrapers for the 0.0.4 text format.
     */
    public const CONTENT_TYPE = 'text/plain; version=0.0.4; charset=utf-8';

    public function render(MetricSink $registry): string
    {
        $families = $registry->families();
        ksort($families, SORT_STRING);

        $lines = [];

        foreach ($families as $name => $family) {
            $help = self::escapeHelp($family['help']);
            $lines[] = '# HELP ' . $name . ' ' . $help;
            $lines[] = '# TYPE ' . $name . ' ' . $family['type'];

            foreach ($family['samples'] as $sample) {
                $lines[] = self::renderSample($name . ( $sample['suffix'] ?? '' ), $sample['labels'], $sample['value']);
            }
        }

        // Trailing newline: Prometheus' own exposition examples end the body
        // with one; many parsers reject a final line without it.
        return $lines === [] ? '' : implode("\n", $lines) . "\n";
    }

    /**
     * @param array<string, string> $labels
     */
    private static function renderSample(string $name, array $labels, float $value): string
    {
        $line = $name;

        if ($labels !== []) {
            $pairs = [];
            foreach ($labels as $key => $val) {
                $pairs[] = $key . '="' . self::escapeLabelValue((string) $val) . '"';
            }
            $line .= '{' . implode(',', $pairs) . '}';
        }

        return $line . ' ' . self::formatValue($value);
    }

    /**
     * Prometheus value formatting: integers stay integral, floats keep a stable
     * representation, and the special +Inf/-Inf/NaN tokens are emitted verbatim.
     */
    private static function formatValue(float $value): string
    {
        if (is_nan($value)) {
            return 'NaN';
        }

        if (is_infinite($value)) {
            return $value > 0 ? '+Inf' : '-Inf';
        }

        if ($value === floor($value) && abs($value) < 1.0e15) {
            return (string) (int) $value;
        }

        // Trim trailing zeros from a high-precision representation so output is
        // both deterministic and compact (e.g. 0.5 not 0.50000000).
        $formatted = rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');

        return $formatted === '' || $formatted === '-0' ? '0' : $formatted;
    }

    /**
     * HELP text escaping: backslash and newline only (label braces/quotes are
     * literal here).
     */
    private static function escapeHelp(string $help): string
    {
        return str_replace(['\\', "\n"], ['\\\\', '\\n'], $help);
    }

    /**
     * Label value escaping per the exposition format: backslash, double quote
     * and newline.
     */
    private static function escapeLabelValue(string $value): string
    {
        return str_replace(['\\', '"', "\n"], ['\\\\', '\\"', '\\n'], $value);
    }
}
