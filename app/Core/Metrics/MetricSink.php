<?php

declare(strict_types = 1);

namespace Flute\Core\Metrics;

/**
 * The metric store contract other code feeds and the renderer reads; it keeps MetricRegistry final while tests use doubles.
 *
 * @phpstan-type Family array{help:string, type:string, samples:list<array{labels:array<string,string>, value:float, suffix?:string}>}
 */
interface MetricSink
{
    /**
     * @param array<string, mixed> $labels
     */
    public function counter(string $name, float $delta = 1.0, array $labels = [], string $help = ''): void;

    /**
     * @param array<string, mixed> $labels
     */
    public function gauge(string $name, float $value, array $labels = [], string $help = ''): void;

    /**
     * @param array<string, mixed> $labels
     */
    public function observe(string $name, float $value, array $labels = [], string $help = ''): void;

    /**
     * @return array<string, array{help:string, type:string, samples:list<array{labels:array<string,string>, value:float, suffix?:string}>}>
     */
    public function families(): array;
}
