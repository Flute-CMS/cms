<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\UI\Support\ChartPeriod;
use Flute\Admin\UI\Support\ChartRows;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Services\Minor;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ChartTotalsTest extends IntegrationTestCase
{
    protected static function ownedTables(): array
    {
        return ['payment_invoices', 'users'];
    }

    public function test_bucket_totals_in_sql_match_the_rows_grouped_in_php(): void
    {
        $this->bootApp();
        $user = new User();
        $user->name = 'PHPUnit Chart';
        $user->email = 'phpunit_chart_' . bin2hex(random_bytes(6)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();
        $period = ChartPeriod::preset('7d');
        $starts = $period->starts();

        foreach ([
            [$starts[1], '10.10'],
            [$starts[1] + 59, '0.20'],
            [$starts[4] - 1, '5.55'],
            [$starts[6] + 3600, '1.01'],
        ] as [$at, $amount]) {
            $invoice = new PaymentInvoice();
            $invoice->user = $user;
            $invoice->gateway = 'phpunit-chart';
            $invoice->transactionId = 'chart-' . bin2hex(random_bytes(6));
            $invoice->amount = (float) $amount;
            $invoice->originalAmount = (float) $amount;
            $invoice->isPaid = true;
            $invoice->paidAt = new \DateTimeImmutable('@' . $at);
            $invoice->save();
        }

        $where = static fn($q) => $q->where('isPaid', true)->where('gateway', 'phpunit-chart');
        $totals = ChartRows::totals(
            PaymentInvoice::class,
            'paidAt',
            'paid_at',
            $period,
            ['amount' => 'amount'],
            $where,
        );
        $rows = ChartRows::fetch(PaymentInvoice::class, 'paidAt', 'paid_at', $period, ['amount' => 'amount'], $where);

        $expectedCount = $period->collect($rows, static fn(array $r): int => (int) $r['t'], count(...), 0);
        $expectedSum = $period->collect(
            $rows,
            static fn(array $r): int => (int) $r['t'],
            static fn(array $b): int => array_sum(array_map(static fn(array $r): int => Minor::of(
                (string) $r['amount'],
            ), $b)),
            0,
        );

        self::assertSame($expectedCount, array_column($totals, 'count'));
        self::assertSame([0, 2, 0, 1, 0, 0, 1], array_slice(array_column($totals, 'count'), 0, 7));
        $mine = ChartRows::totals(
            PaymentInvoice::class,
            'paidAt',
            'paid_at',
            $period,
            ['amount' => 'amount'],
            static fn($q) => $where($q)->where('user.id', $user->id),
        );
        self::assertSame(array_column($totals, 'count'), array_column($mine, 'count'), 'the user join adds no rows');

        self::assertSame($expectedSum, array_map(static fn(array $b): int => $b['count'] > 0
            ? Minor::of((string) $b['amount'])
            : 0, $totals));
    }
}
