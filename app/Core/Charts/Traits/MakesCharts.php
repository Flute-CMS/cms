<?php

declare(strict_types = 1);

namespace Flute\Core\Charts\Traits;

use Flute\Core\Charts\AreaChart;
use Flute\Core\Charts\BarChart;
use Flute\Core\Charts\DonutChart;
use Flute\Core\Charts\HeatMapChart;
use Flute\Core\Charts\HorizontalBar;
use Flute\Core\Charts\LineChart;
use Flute\Core\Charts\PieChart;
use Flute\Core\Charts\PolarAreaChart;
use Flute\Core\Charts\RadarChart;
use Flute\Core\Charts\RadialChart;

trait MakesCharts
{
    public function pieChart(): PieChart
    {
        return new PieChart();
    }

    public function donutChart(): DonutChart
    {
        return new DonutChart();
    }

    public function radialChart(): RadialChart
    {
        return new RadialChart();
    }

    public function polarAreaChart(): PolarAreaChart
    {
        return new PolarAreaChart();
    }

    public function lineChart(): LineChart
    {
        return new LineChart();
    }

    public function areaChart(): AreaChart
    {
        return new AreaChart();
    }

    public function barChart(): BarChart
    {
        return new BarChart();
    }

    public function horizontalBarChart(): HorizontalBar
    {
        return new HorizontalBar();
    }

    public function heatMapChart(): HeatMapChart
    {
        return new HeatMapChart();
    }

    public function radarChart(): RadarChart
    {
        return new RadarChart();
    }
}
