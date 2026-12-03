<?php

declare(strict_types = 1);

namespace Flute\Core\Charts\Traits;

use Symfony\Component\HttpFoundation\JsonResponse;

trait BuildsOptions
{
    public function toJson(): JsonResponse
    {
        $options = [
            'chart' => [
                'type' => $this->type(),
                'height' => $this->height(),
                'width' => $this->width(),
                'toolbar' => json_decode($this->toolbar()),
                'zoom' => json_decode($this->zoom()),
                'fontFamily' => $this->fontFamily(),
                'foreColor' => $this->foreColor(),
                'sparkline' => json_decode($this->sparkline()),
                'stacked' => $this->stacked(),
            ],
            'plotOptions' => [
                'bar' => json_decode($this->horizontal()),
            ],
            'colors' => json_decode($this->colors()),
            'series' => json_decode($this->dataset()),
            'dataLabels' => json_decode($this->dataLabels()),
            'theme' => [
                'mode' => $this->theme,
            ],
            'title' => [
                'text' => $this->title(),
            ],
            'subtitle' => [
                'text' => $this->subtitle() ? $this->subtitle() : '',
                'align' => $this->subtitlePosition() ? $this->subtitlePosition() : '',
            ],
            'xaxis' => [
                'categories' => json_decode($this->xAxis()),
            ],
            'grid' => json_decode($this->grid()),
            'markers' => json_decode($this->markers()),
            'legend' => [
                'show' => $this->showLegend(),
            ],
        ];

        if ($this->labels()) {
            $options['labels'] = $this->labels();
        }

        if ($this->stroke()) {
            $options['stroke'] = json_decode($this->stroke());
        }

        return json([
            'id' => $this->id(),
            'options' => $options,
        ]);
    }

    public function getChartOptions(): array
    {
        $options = [
            'theme' => [
                'mode' => $this->theme(),
            ],
            'chart' => [
                'type' => $this->type(),
                'height' => $this->height(),
                'width' => $this->width(),
                'toolbar' => json_decode($this->toolbar(), true),
                'zoom' => json_decode($this->zoom(), true),
                'sparkline' => json_decode($this->sparkline(), true),
                'background' => $this->background(),
            ],
            'plotOptions' => [
                'bar' => json_decode($this->horizontal(), true),
            ],
            'colors' => json_decode($this->colors(), true),
            'series' => json_decode($this->dataset(), true),
            'dataLabels' => json_decode($this->dataLabels(), true),
            'title' => [
                'text' => $this->title(),
                'offsetX' => 20,
                'style' => [
                    'fontSize' => '24px',
                    'fontWeight' => '600',
                    'cssClass' => 'apexcharts-yaxis-title',
                ],
            ],
            'subtitle' => [
                'text' => $this->subtitle(),
                'align' => $this->subtitlePosition(),
                'offsetX' => 20,
                'style' => [
                    'fontSize' => '14px',
                    'cssClass' => 'apexcharts-yaxis-title',
                ],
            ],
            'xaxis' => [
                'categories' => json_decode($this->xAxis(), true),
            ],
            'grid' => json_decode($this->grid(), true),
            'markers' => json_decode($this->markers(), true),
            'legend' => [
                'show' => $this->showLegend(),
            ],
        ];

        if ($this->labels()) {
            $options['labels'] = $this->labels();
        }

        if ($this->type() === 'pie') {
            $options['stroke'] = [
                'show' => false,
            ];
        }

        if ($this->stroke()) {
            $options['stroke'] = json_decode($this->stroke(), true);
        }

        if ($this->stacked()) {
            $options['chart']['stacked'] = $this->stacked();
        }

        return $options;
    }
}
