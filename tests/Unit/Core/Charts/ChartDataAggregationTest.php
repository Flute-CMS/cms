<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Charts;

use Flute\Core\Charts\BarChart;
use Flute\Core\Charts\DonutChart;
use Flute\Tests\Support\FluteTestCase;

final class ChartDataAggregationTest extends FluteTestCase
{
    public function test_complex_chart_appends_series_from_empty_dataset(): void
    {
        $chart = ( new BarChart() )->addBar('Kills', [10, 12]);

        self::assertSame(
            [
                ['name' => 'Kills', 'data' => [10, 12]],
            ],
            $chart->getChartOptions()['series'],
        );
    }

    public function test_complex_chart_recovers_from_malformed_dataset_shape(): void
    {
        $chart = ( new BarChart() )->setDataset(['not' => 'a series list'])->addBar('Revenue', [100, 250]);

        self::assertSame(
            [
                ['name' => 'Revenue', 'data' => [100, 250]],
            ],
            $chart->getChartOptions()['series'],
        );
    }

    public function test_simple_chart_normalizes_associative_series_to_apex_list(): void
    {
        $chart = ( new DonutChart() )->addPieces(['vip' => 2, 'premium' => 5]);

        self::assertSame([2, 5], $chart->getChartOptions()['series']);
    }

    public function test_to_viz_maps_apex_style_charts_onto_the_chart_kit(): void
    {
        $bar = (new BarChart())
            ->addBar('Kills', [10, 12])
            ->setXAxis(['Mon', 'Tue'])
            ->setStacked();
        self::assertSame(
            [
                'type' => 'bar',
                'labels' => ['Mon', 'Tue'],
                'series' => [['name' => 'Kills', 'data' => [10, 12]]],
                'stacked' => true,
            ],
            $bar->toViz(),
        );

        $donut = ( new DonutChart() )->addPieces(['vip' => 2, 'premium' => 5])->setLabels(['VIP', 'Premium']);
        self::assertSame(
            ['type' => 'donut', 'labels' => ['VIP', 'Premium'], 'series' => [['name' => '', 'data' => [2, 5]]]],
            $donut->toViz(),
        );

        self::assertSame('hbar', ( new \Flute\Core\Charts\HorizontalBar() )->toViz()['type']);
        self::assertSame(
            ['type' => 'sparkline', 'mode' => 'line'],
            array_slice((new \Flute\Core\Charts\LineChart())->setSparkline()->toViz(), 0, 2),
        );
    }

    public function test_labels_drop_empty_malformed_values_but_keep_zero_labels(): void
    {
        $chart = ( new DonutChart() )->setLabels(['VIP', '', null, '0', 0, ['bad'], 'Pro "Plus"']);

        self::assertSame(['VIP', '0', '0', 'Pro "Plus"'], $chart->labels());
        self::assertSame('["VIP","0","0","Pro \"Plus\""]', $chart->transformLabels($chart->labels()));
    }

    public function test_default_options_carry_the_font_family_as_given(): void
    {
        $chart = ( new BarChart() )->setFontFamily('Inter');

        self::assertSame('Inter', $chart->getOptions()['chart']['fontFamily']);
    }
}
