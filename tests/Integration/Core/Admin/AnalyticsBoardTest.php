<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\Packages\Dashboard\Queries\AnalyticsBoard;
use Flute\Admin\UI\Support\ChartPeriod;
use Flute\Admin\UI\Support\ChartSources;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AnalyticsBoardTest extends IntegrationTestCase
{
    private const GROUP = 'q3b.group';

    /** @var array<string, int> */
    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApp();

        $this->source('q3b.sales', 'q3b.money', [3, 4, 5]);
        $this->source('q3b.secret', 'q3b.boss', [9]);
        $this->source('q3b.hidden', 'q3b.money', [1]);
        ChartSources::register('q3b.broken', 'q3b.money', static fn() => throw new RuntimeException('down'));

        ChartSources::describe('q3b.sales', self::GROUP, 'q3b.sales.title', 'bar', ['shop' => 7]);
        ChartSources::describe('q3b.secret', self::GROUP, 'q3b.secret.title');
        ChartSources::describe('q3b.broken', self::GROUP, 'q3b.broken.title');
        ChartSources::describe('q3b.ghost', self::GROUP, 'q3b.ghost.title');
    }

    public function test_only_described_and_permitted_sources_reach_the_screen(): void
    {
        $charts = $this->charts(false, static fn(string $permission): bool => $permission === 'q3b.money');

        self::assertSame(['q3b.sales', 'q3b.broken'], array_column($charts, 'name'));
        self::assertSame('bar', $charts[0]['type']);
        self::assertSame(12, $charts[0]['total']);
        self::assertNull($charts[0]['previous']);
        self::assertArrayNotHasKey('q3b.secret', $this->calls);
        self::assertArrayNotHasKey('q3b.hidden', $this->calls);
    }

    public function test_viewer_without_any_right_gets_no_group_and_no_source_runs(): void
    {
        self::assertSame([], $this->charts(false, static fn(): bool => false));
        self::assertSame([], $this->calls);
        self::assertSame([], $this->rows(static fn(): bool => false));
    }

    public function test_failing_source_is_an_empty_chart_beside_working_ones(): void
    {
        $charts = $this->charts(false, static fn(): bool => true);

        self::assertSame(['q3b.sales', 'q3b.secret', 'q3b.broken'], array_column($charts, 'name'));
        self::assertSame([], $charts[2]['config']['series']);
        self::assertNull($charts[2]['total']);
    }

    public function test_each_source_is_asked_once_and_twice_when_compared(): void
    {
        $this->charts(false, static fn(): bool => true);
        self::assertSame(['q3b.sales' => 1, 'q3b.secret' => 1], $this->calls);

        $this->calls = [];
        $charts = $this->charts(true, static fn(): bool => true);
        self::assertSame(['q3b.sales' => 2, 'q3b.secret' => 2], $this->calls);
        self::assertSame(12, $charts[0]['previous']);
        self::assertCount(2, $charts[0]['config']['series']);
    }

    public function test_payment_sources_read_the_invoices_once_per_period(): void
    {
        \Flute\Admin\Packages\Payment\Support\PaymentCharts::register();
        $reads = static function (ChartPeriod $period): int {
            \Flute\Core\Database\DatabaseTimingLogger::reset();
            foreach (['payments.revenue', 'payments.paid', 'payments.avg_check'] as $name) {
                self::assertIsArray(ChartSources::resolve($name, $period, [], static fn(): bool => true));
            }

            return count(array_filter(\Flute\Core\Database\DatabaseTimingLogger::getQueries(), static fn(array $query): bool => str_contains(
                (string) json_encode($query),
                'payment_invoices',
            )));
        };

        $period = ChartPeriod::preset('30d');
        self::assertSame(1, $reads($period));
        self::assertSame(0, $reads($period), 'the same period is not read again within the request');
        self::assertSame(1, $reads(ChartPeriod::preset('7d')), 'another period is another read');
    }

    public function test_export_rows_cannot_run_as_formulas(): void
    {
        $rows = array_values(array_filter(
            $this->rows(static fn(string $permission): bool => $permission === 'q3b.money'),
            static fn(array $row): bool => $row[1] === 'q3b.sales.title',
        ));

        self::assertCount(3, $rows);
        self::assertSame("'=q3b.sales", $rows[0][2]);
        self::assertSame([3, 4, 5], array_column($rows, 4));
    }

    /** @return list<array<string, mixed>> */
    private function charts(bool $compare, callable $can): array
    {
        foreach (AnalyticsBoard::build(ChartPeriod::preset('7d'), $compare, $can) as $group) {
            if ($group['group'] === self::GROUP) {
                return $group['charts'];
            }
        }

        return [];
    }

    /** @return list<list<string|int|float>> */
    private function rows(callable $can): array
    {
        return array_values(array_filter(
            AnalyticsBoard::rows(ChartPeriod::preset('7d'), $can),
            static fn(array $row): bool => $row[0] === self::GROUP,
        ));
    }

    /** @param list<int> $data */
    private function source(string $name, string $permission, array $data): void
    {
        ChartSources::register($name, $permission, function (ChartPeriod $period, array $params) use ($name, $data) {
            $this->calls[$name] = ( $this->calls[$name] ?? 0 ) + 1;

            return [
                'labels' => ['a', 'b', 'c'],
                'x' => $period->x(),
                'series' => [['name' => '=' . $name, 'data' => $data]],
            ];
        });
    }
}
