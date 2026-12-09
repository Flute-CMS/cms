<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Queries;

use Cycle\Database\Injection\Fragment;
use Cycle\Database\Injection\Parameter;
use Cycle\Database\Query\SelectQuery;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\PaymentReversalRecord;
use Flute\Core\Modules\Payments\Services\Minor;

/**
 * Read model for Sales → Refunds & disputes: every refund and dispute event, newest first; the row id is the invoice id.
 */
final class ChargebackListQuery
{
    private const TYPES = [
        'refund' => ['refund'],
        'dispute' => ['dispute_opened', 'dispute_won', 'dispute_lost'],
    ];

    /**
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function paginate(TableState $state): array
    {
        $blockedOnly = ( $state->filters()['status'] ?? '' ) === 'blocked';
        $select = $this->build($state, $blockedOnly);
        $total = $select->count();

        $items = $select
            ->load('invoice.user')
            ->load('invoice.currency')
            ->load('actor')
            ->orderBy(
                'createdAt',
                $state->sort() !== null && strtoupper($state->direction()) === 'ASC' ? 'ASC' : 'DESC',
            )
            ->limit($state->perPage())
            ->offset($state->offset())
            ->fetchAll();

        $open = $blockedOnly ? [] : self::openForPage($items);
        $rows = [];
        foreach ($items as $record) {
            $rows[] = $this->toRow($record, $blockedOnly || isset($open[$record->invoice->id]));
        }

        return ['rows' => $rows, 'total' => $total];
    }

    /** Players who cannot buy right now (an open chargeback left a debt). */
    public static function blockedCount(): int
    {
        // Players, not chargebacks: one player may have several open.
        return (int) db()
            ->select([new Fragment('COUNT(DISTINCT user_id)')])
            ->from('payment_chargebacks')
            ->where('resolved_at', null)
            ->run()
            ->fetchColumn();
    }

    private static function openChargebacks(): SelectQuery
    {
        return db()->select('invoice_id')->from('payment_chargebacks')->where('resolved_at', null);
    }

    /**
     * @param array<PaymentReversalRecord> $records
     * @return array<int, true>
     */
    private static function openForPage(array $records): array
    {
        if ($records === []) {
            return [];
        }

        $ids = array_values(array_unique(array_map(
            static fn(PaymentReversalRecord $record): int => $record->invoice->id,
            $records,
        )));
        $rows = self::openChargebacks()
            ->where('invoice_id', 'in', new Parameter($ids))
            ->fetchAll(\PDO::FETCH_COLUMN);

        return array_fill_keys($rows, true);
    }

    /** @return \Cycle\ORM\Select<PaymentReversalRecord> */
    private function build(TableState $state, bool $blockedOnly): \Cycle\ORM\Select
    {
        $select = PaymentReversalRecord::query();

        $q = trim($state->search());
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $select->where(static function ($w) use ($like): void {
                $w
                    ->where('invoice.user.name', 'like', $like)
                    ->orWhere('invoice.user.login', 'like', $like)
                    ->orWhere('invoice.transactionId', 'like', $like);
            });
        }

        $filters = $state->filters();
        $types = self::TYPES[(string) ( $filters['type'] ?? '' )] ?? null;
        if ($types !== null) {
            $select->where('type', 'in', new Parameter($types));
        }

        if ($blockedOnly) {
            $select->where('invoice_id', 'in', self::openChargebacks());
        }

        return $select;
    }

    /** @return array<string, mixed> */
    private function toRow(PaymentReversalRecord $record, bool $blocked): array
    {
        $invoice = $record->invoice;
        $user = $invoice->user;
        $unit = (string) config('lk.currency_view', '');
        $currency = $invoice->currency->code ?? $unit;

        return [
            'id' => $invoice->id,
            '_href' => (string) url('/admin/payment/invoices/' . $invoice->id),
            'createdAt' => $record->createdAt->format(default_date_format()),
            'type' => __('admin-payment.reversals.type.' . $record->type),
            'userId' => $user->id,
            'name' => $user->name,
            'login' => $user->login ?? '',
            'avatar' => $user->avatar ?? '',
            'user' => $user->name,
            'transaction' => $invoice->transactionId,
            'amount' => $record->gatewayAmountMinor !== null
                ? format_amount(
                    $record->gatewayAmountMinor / ( 10 ** ( $record->gatewayAmountPlaces ?? Minor::PLACES ) ),
                    $record->gatewayAmountPlaces ?? Minor::PLACES,
                )
                . ' '
                . $currency
                : '—',
            'balance' => $record->balanceDelta != 0
                ? ( $record->balanceDelta > 0 ? '+' : '' ) . format_amount($record->balanceDelta) . ' ' . $unit
                : '—',
            'by' => $record->actor->name ?? __('admin-payment.invoice.provider'),
            'reason' => $record->reason,
            'blocked' => $blocked,
            'status' => $blocked ? __('admin-payment.chargebacks.status_open') : '',
        ];
    }
}
