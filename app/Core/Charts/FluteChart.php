<?php

declare(strict_types = 1);

namespace Flute\Core\Charts;

use Flute\Core\Charts\Traits\BuildsOptions;
use Flute\Core\Charts\Traits\ConfiguresChart;
use Flute\Core\Charts\Traits\HasOptions;
use Flute\Core\Charts\Traits\MakesCharts;
use Illuminate\View\View;
use Nette\Utils\Random;

class FluteChart
{
    use HasOptions;
    use MakesCharts;
    use ConfiguresChart;
    use BuildsOptions;

    public string $id;

    protected string $title = '';

    protected string $subtitle = '';

    protected string $subtitlePosition = 'left';

    protected string $type = 'donut';

    protected array $labels = [];

    protected string $fontFamily = 'Manrope';

    protected string $foreColor = '#fff';

    protected string $dataset = '';

    protected int $height = 500;

    protected string|int $width = '100%';

    protected string $colors;

    protected string $horizontal;

    protected string $xAxis;

    protected string $grid;

    protected string $markers;

    protected bool $stacked = false;

    protected bool $showLegend = true;

    protected string $stroke = '';

    protected string $toolbar;

    protected string $zoom;

    protected string $dataLabels;

    protected string $theme = 'dark';

    protected string $background = 'transparent';

    protected string $sparkline;

    public function __construct()
    {
        $this->id = Random::generate(10);
        $this->horizontal = json_encode(['horizontal' => false], JSON_THROW_ON_ERROR);
        $this->colors = json_encode([
            '#3b82f6',
            '#10b981',
            '#f59e0b',
            '#ef4444',
            '#8b5cf6',
            '#06b6d4',
            '#f97316',
            '#ec4899',
            '#14b8a6',
            '#6366f1',
            '#84cc16',
            '#a855f7',
            '#22d3ee',
        ], JSON_THROW_ON_ERROR);
        $this->setXAxis([]);
        $this->setDataset([]);
        $this->fontFamily = 'Manrope';
        $this->grid = json_encode(['show' => false], JSON_THROW_ON_ERROR);
        $this->markers = json_encode(['show' => false], JSON_THROW_ON_ERROR);
        $this->toolbar = json_encode(['show' => false], JSON_THROW_ON_ERROR);
        $this->zoom = json_encode(['enabled' => true], JSON_THROW_ON_ERROR);
        $this->dataLabels = json_encode(['enabled' => false], JSON_THROW_ON_ERROR);
        $this->sparkline = json_encode(['enabled' => false], JSON_THROW_ON_ERROR);
    }

    public function transformLabels(array $array): string
    {
        return json_encode($this->normalizeLabels($array), JSON_THROW_ON_ERROR);
    }

    private function normalizeLabels(array $labels): array
    {
        $normalized = [];

        foreach ($labels as $label) {
            if ($label === null || $label === '') {
                continue;
            }

            if (!is_scalar($label) && !$label instanceof \Stringable) {
                continue;
            }

            $normalized[] = (string) $label;
        }

        return $normalized;
    }

    public function container(): View
    {
        return render('Core/Charts/Views/container', [
            'id' => $this->id(),
            'height' => $this->height,
            'width' => $this->width,
            'chart' => $this,
        ]);
    }

    /**
     * @deprecated The chart kit mounts every `container()` by itself; kept so
     *             callers printing `container()` + `script()` keep working.
     */
    public function script(): string
    {
        return '';
    }

    /**
     * This chart as a chart-kit config. The kit draws in the admin palette, so colors, fonts, toolbar, zoom, markers and grid no longer apply.
     *
     * @return array<string, mixed>
     */
    public function toViz(): array
    {
        $horizontal = (bool) ( json_decode($this->horizontal, true)['horizontal'] ?? false );
        $sparkline = (bool) ( json_decode($this->sparkline, true)['enabled'] ?? false );
        $type = match ($this->type) {
            'line' => 'line',
            'area' => 'area',
            'donut', 'pie', 'polarArea' => 'donut',
            'radialBar' => 'meter',
            default => $horizontal ? 'hbar' : 'bar',
        };

        $dataset = json_decode($this->dataset, true);
        $dataset = is_array($dataset) ? array_values($dataset) : [];
        $flat = $dataset !== [] && !is_array($dataset[0]);
        $series = $flat
            ? [['name' => '', 'data' => $dataset]]
            : array_map(
                static fn($s): array => [
                    'name' => (string) ( $s['name'] ?? '' ),
                    'data' => array_values((array) ( $s['data'] ?? [] )),
                ],
                array_filter($dataset, 'is_array'),
            );

        $labels = $this->labels !== [] ? $this->labels : (array) json_decode($this->xAxis, true);
        $curve = (string) ( json_decode($this->stroke ?: '{}', true)['curve'] ?? '' );

        if ($sparkline && in_array($type, ['line', 'area', 'bar'], true)) {
            $mode = $type === 'bar' ? 'bars' : 'line';
            $type = 'sparkline';
        }

        return array_filter(
            [
                'type' => $type,
                'mode' => $mode ?? null,
                'labels' => array_values($labels),
                'series' => $series,
                'max' => $type === 'meter' ? 100 : null,
                'stacked' => $this->stacked ?: null,
                'curve' => $curve === 'straight' || $curve === 'stepline' ? 'straight' : null,
                'legend' => $this->showLegend ? null : false,
                'label' => $this->title !== '' ? $this->title : null,
            ],
            static fn($v) => $v !== null,
        );
    }

    public function background(): string
    {
        return $this->background;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function subtitle(): string
    {
        return $this->subtitle;
    }

    public function subtitlePosition(): string
    {
        return $this->subtitlePosition;
    }

    public function type(): string
    {
        return $this->type;
    }

    public function fontFamily(): string
    {
        return $this->fontFamily;
    }

    public function foreColor(): string
    {
        return $this->foreColor;
    }

    public function labels(): array
    {
        return $this->labels;
    }

    public function dataset(): string
    {
        return $this->dataset;
    }

    public function height(): int
    {
        return $this->height;
    }

    public function width(): string
    {
        return (string) $this->width;
    }

    public function colors(): string
    {
        return $this->colors;
    }

    public function horizontal(): string
    {
        return $this->horizontal;
    }

    public function xAxis(): string
    {
        return $this->xAxis;
    }

    public function grid(): string
    {
        return $this->grid;
    }

    public function markers(): string
    {
        return $this->markers;
    }

    public function stroke(): string
    {
        return $this->stroke;
    }

    public function toolbar(): string
    {
        return $this->toolbar;
    }

    public function zoom(): string
    {
        return $this->zoom;
    }

    public function dataLabels(): string
    {
        return $this->dataLabels;
    }

    public function sparkline(): string
    {
        return $this->sparkline;
    }

    public function theme(): string
    {
        return $this->theme;
    }

    public function stacked(): bool
    {
        return $this->stacked;
    }

    public function showLegend(): string
    {
        return $this->showLegend ? 'true' : 'false';
    }
}
