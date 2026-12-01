<?php

declare(strict_types = 1);

namespace Flute\Core\Charts\Traits;

use Flute\Core\Charts\FluteChart;

trait ConfiguresChart
{
    /**
     * @deprecated deprecated since version 2.0
     * @return $this
     */
    public function setType(?string $type = null): FluteChart
    {
        $this->type = $type ?? $this->type;

        return $this;
    }

    public function setBackground(string $background): FluteChart
    {
        $this->background = $background;

        return $this;
    }

    public function setFontFamily(string $fontFamily): FluteChart
    {
        $this->fontFamily = $fontFamily;

        return $this;
    }

    public function setFontColor(string $fontColor): FluteChart
    {
        $this->foreColor = $fontColor;

        return $this;
    }

    public function setDataset(array $dataset): FluteChart
    {
        $this->dataset = json_encode($dataset, JSON_THROW_ON_ERROR);

        return $this;
    }

    public function setHeight(int $height): FluteChart
    {
        $this->height = $height;

        return $this;
    }

    public function setWidth(string|int $width): FluteChart
    {
        $this->width = $width;

        return $this;
    }

    public function setColors(array $colors): FluteChart
    {
        $this->colors = json_encode($colors, JSON_THROW_ON_ERROR);

        return $this;
    }

    public function setHorizontal(bool $horizontal): FluteChart
    {
        $this->horizontal = json_encode(['horizontal' => $horizontal], JSON_THROW_ON_ERROR);

        return $this;
    }

    public function setTitle(string $title): FluteChart
    {
        $this->title = $title;

        return $this;
    }

    public function setSubtitle(string $subtitle, string $position = 'left'): FluteChart
    {
        $this->subtitle = $subtitle;
        $this->subtitlePosition = $position;

        return $this;
    }

    public function setLabels(array $labels): FluteChart
    {
        $this->labels = $this->normalizeLabels($labels);

        return $this;
    }

    public function setXAxis(array $categories): FluteChart
    {
        $this->xAxis = json_encode($categories, JSON_THROW_ON_ERROR);

        return $this;
    }

    public function setGrid(string $color = '#e5e5e5', float $opacity = 0.1): FluteChart
    {
        $this->grid = json_encode([
            'show' => true,
            'row' => [
                'colors' => [$color, 'transparent'],
                'opacity' => $opacity,
            ],
        ], JSON_THROW_ON_ERROR);

        return $this;
    }

    public function setMarkers(array $colors = [], int $width = 4, int $hoverSize = 7): FluteChart
    {
        if (empty($colors)) {
            $colors = [
                '#008FFB',
                '#00E396',
                '#feb019',
                '#ff455f',
                '#775dd0',
                '#80effe',
                '#0077B5',
                '#ff6384',
                '#c9cbcf',
                '#0057ff',
                '#00a9f4',
                '#2ccdc9',
                '#5e72e4',
            ];
        }

        $this->markers = json_encode([
            'size' => $width,
            'colors' => $colors,
            'strokeColors' => '#fff',
            'strokeWidth' => $width / 2,
            'hover' => [
                'size' => $hoverSize,
            ],
        ], JSON_THROW_ON_ERROR);

        return $this;
    }

    public function setStroke(int $width, array $colors = [], string $curve = 'straight'): FluteChart
    {
        if (empty($colors)) {
            $colors = [
                '#008FFB',
                '#00E396',
                '#feb019',
                '#ff455f',
                '#775dd0',
                '#80effe',
                '#0077B5',
                '#ff6384',
                '#c9cbcf',
                '#0057ff',
                '#00a9f4',
                '#2ccdc9',
                '#5e72e4',
            ];
        }

        $this->stroke = json_encode([
            'show' => true,
            'width' => $width,
            'colors' => $colors,
            'curve' => $curve,
        ], JSON_THROW_ON_ERROR);

        return $this;
    }

    public function setToolbar(bool $show, bool $zoom = true): FluteChart
    {
        $this->toolbar = json_encode(['show' => $show], JSON_THROW_ON_ERROR);
        $this->zoom = json_encode(['enabled' => $zoom ? $zoom : false], JSON_THROW_ON_ERROR);

        return $this;
    }

    public function setDataLabels(bool $enabled = true): FluteChart
    {
        $this->dataLabels = json_encode(['enabled' => $enabled], JSON_THROW_ON_ERROR);

        return $this;
    }

    public function setTheme(string $theme): FluteChart
    {
        $this->theme = $theme;

        return $this;
    }

    public function setSparkline(bool $enabled = true): FluteChart
    {
        $this->sparkline = json_encode(['enabled' => $enabled], JSON_THROW_ON_ERROR);

        return $this;
    }

    public function setStacked(bool $stacked = true): FluteChart
    {
        $this->stacked = $stacked;

        return $this;
    }

    public function setShowLegend(bool $showLegend = true): self
    {
        $this->showLegend = $showLegend;

        return $this;
    }
}
