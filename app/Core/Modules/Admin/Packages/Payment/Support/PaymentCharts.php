<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Support;

use Flute\Admin\UI\Support\ChartPeriod;
use Flute\Admin\UI\Support\ChartRows;
use Flute\Admin\UI\Support\ChartSources;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\PromoCodeUsage;
use Flute\Core\Modules\Payments\Services\Minor;
use Flute\Core\Runtime\RequestMark;

/**
 * Chart sources of the payments area (all admin.payments); gateway and user narrow the invoice sources, promo is required by promo.uses.
 * Revenue and paid count go by paid date; avg_check's `total` is the overall average. Empty buckets are 0, not gaps.
 */
final class PaymentCharts
{
    public const PERMISSION = 'admin.payments';

    private static ?RequestMark $mark = null;

    /** @var array<string, list<array{count: int, ...<string, int|string|null>}>> */
    private static array $paid = [];

    public static function register(): void
    {
        ChartSources::register('payments.revenue', self::PERMISSION, static fn(
            ChartPeriod $p,
            array $params,
        ): array => self::invoices($p, $params, 'revenue'));
        ChartSources::register('payments.paid', self::PERMISSION, static fn(
            ChartPeriod $p,
            array $params,
        ): array => self::invoices($p, $params, 'paid'));
        ChartSources::register('payments.avg_check', self::PERMISSION, static fn(
            ChartPeriod $p,
            array $params,
        ): array => self::invoices($p, $params, 'avg'));
        ChartSources::register('promo.uses', self::PERMISSION, self::promoUses(...));
        ChartSources::describe('payments.revenue', 'admin.shell.nav.store', 'admin.chart.metrics.revenue', 'bar');
        ChartSources::describe('payments.paid', 'admin.shell.nav.store', 'admin.chart.metrics.paid', 'bar');
        ChartSources::describe('payments.avg_check', 'admin.shell.nav.store', 'admin.chart.metrics.avg', 'bar');
        \Flute\Admin\UI\Home\TrendWidget::add('revenue', 'payments.revenue', 'admin.chart.metrics.revenue', 20);
        \Flute\Admin\UI\Home\StatWidget::add('revenue', 'payments.revenue', 'admin-home.status.revenue_today', 90);
    }

    /**
     * Whether any paid invoice matches (`gateway` adapter / `user` id): pages
     * show a revenue chart only when there is something to draw.
     *
     * @param array{gateway?: string, user?: int} $params
     */
    public static function hasPaid(array $params): bool
    {
        try {
            $query = db()->table('payment_invoices')->select('id')->where('is_paid', true);
            if (isset($params['gateway'])) {
                $query->where('gateway', $params['gateway']);
            }
            if (isset($params['user'])) {
                $query->where('user_id', $params['user']);
            }

            // Not count(): COUNT(*) … LIMIT 1 still counts every paid invoice.
            return $query->limit(1)->fetchAll() !== [];
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Chart card component for paid revenue, e.g. under a gateway or a player.
     *
     * @param array{gateway?: string, user?: int} $params
     */
    public static function revenueCard(string $id, string $title, array $params): \Flute\Admin\UI\Schema\Component
    {
        return \Flute\Admin\UI\Schema\Component::make('chart', $id)->props([
            'title' => $title,
            'source' => 'payments.revenue',
            'params' => $params,
            'periods' => ['7d', '30d', '90d', 'custom'],
            'period' => '90d',
            'options' => ['type' => 'bar', 'height' => 180],
        ]);
    }

    /**
     * @param array<array-key, mixed> $params
     * @return array<string, mixed>
     */
    private static function invoices(ChartPeriod $period, array $params, string $metric): array
    {
        $gateway = is_string($params['gateway'] ?? null) ? $params['gateway'] : '';
        $user = (int) ( $params['user'] ?? 0 );
        $buckets = self::paid($period, $gateway, $user);
        $sum = static fn(array $b): int => $b['count'] > 0 ? Minor::of((string) ( $b['amount'] ?? '0' )) : 0;
        $currency = (string) config('lk.currency_view', '');

        $data = match ($metric) {
            'paid' => array_map(static fn(array $b): int => $b['count'], $buckets),
            'avg' => array_map(static fn(array $b): ?float => $b['count'] > 0
                ? round(Minor::major($sum($b)) / $b['count'], 2)
                : null, $buckets),
            default => array_map(static fn(array $b): float => Minor::major($sum($b)), $buckets),
        };
        $count = array_sum(array_column($buckets, 'count'));

        $cfg = [
            'labels' => $period->labels(),
            'x' => $period->x(),
            'series' => [['name' => __('admin.chart.metrics.' . $metric), 'data' => $data]],
        ];
        if ($metric !== 'paid') {
            $cfg['suffix'] = $currency;
        }
        if ($metric === 'avg') {
            $cfg['gaps'] = 'baseline';
        }
        if ($metric === 'avg' && $count > 0) {
            $cfg['total'] = round(Minor::major(array_sum(array_map($sum, $buckets))) / $count, 2);
        }

        return $cfg;
    }

    /**
     * The three invoice sources draw one period from one read: the bucket totals are kept
     * for the request that asked.
     *
     * @return list<array{count: int, ...<string, int|string|null>}> per bucket: `count`, `amount` (SUM)
     */
    private static function paid(ChartPeriod $period, string $gateway, int $user): array
    {
        self::$mark ??= new RequestMark();
        if (self::$mark->changed()) {
            self::$paid = [];
        }

        $key = $period->from->getTimestamp() . ':' . $period->to->getTimestamp() . ':' . $user . ':' . $gateway;

        return self::$paid[$key] ??= ChartRows::totals(
            PaymentInvoice::class,
            'paidAt',
            'paid_at',
            $period,
            ['amount' => 'amount'],
            static function ($query) use ($gateway, $user) {
                $query = $query->where('isPaid', true);
                if ($gateway !== '') {
                    $query = $query->where('gateway', $gateway);
                }

                return $user > 0 ? $query->where('user.id', $user) : $query;
            },
        );
    }

    /**
     * @param array<array-key, mixed> $params
     * @return array<string, mixed>
     */
    private static function promoUses(ChartPeriod $period, array $params): array
    {
        $promo = (int) ( $params['promo'] ?? 0 );
        $buckets = $promo > 0
            ? ChartRows::totals(PromoCodeUsage::class, 'used_at', 'used_at', $period, [], static fn($q) => $q->where(
                'promoCode.id',
                $promo,
            ))
            : array_fill(0, count($period->starts()), ['count' => 0]);

        return [
            'labels' => $period->labels(),
            'x' => $period->x(),
            'series' => [[
                'name' => __('admin.chart.metrics.uses'),
                'data' => array_map(static fn(array $b): int => $b['count'], $buckets),
            ]],
        ];
    }
}
