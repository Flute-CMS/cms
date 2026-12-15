<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Queries;

use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Admin\Packages\Payment\Support\InvoiceStatus;
use Flute\Admin\Packages\Payment\Support\PaymentProviders;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Modules\Payments\Services\InvoiceStates;

/**
 * Read model for the invoices table: search, status, gateway and period filters, sort and pagination; the buyer is projected for the identity cell.
 */
final class InvoiceListQuery
{
    /** Sort allow-list: public column key => Cycle entity field. */
    private const SORT = [
        'buyer' => 'user_id',
        'gateway' => 'gateway',
        'amount' => 'amount',
        'isPaid' => 'isPaid',
        'createdAt' => 'createdAt',
    ];

    /**
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function paginate(TableState $state): array
    {
        $total = $this->build($state)->count();

        $field = self::SORT[$state->sort() ?? ''] ?? 'createdAt';
        // Unsorted: the newest invoice first.
        $dir = $state->sort() !== null && strtoupper($state->direction()) === 'ASC' ? 'ASC' : 'DESC';

        $invoices = $this
            ->build($state)
            ->orderBy($field, $dir)
            ->limit($state->perPage())
            ->offset($state->offset())
            ->fetchAll();

        $reversals = InvoiceStatus::reversals($invoices);

        $names = PaymentProviders::gatewayNames();
        $rows = [];
        foreach ($invoices as $invoice) {
            $row = $this->toRow($invoice) + ['status' => InvoiceStatus::of($invoice, $reversals)];
            $row['gateway'] = $names[$row['gateway']] ?? __('admin-payment.table.gateway_removed', [
                ':name' => PaymentProviders::driverName($row['gateway']),
            ]);
            $rows[] = $row;
        }

        return ['rows' => $rows, 'total' => $total];
    }

    /** @return \Cycle\ORM\Select<PaymentInvoice> */
    private function build(TableState $state): \Cycle\ORM\Select
    {
        $select = rep(PaymentInvoice::class)->select()->load('user')->load('currency');

        $q = trim($state->search());
        if ($q !== '') {
            // A transaction id from its start, the way the unique index can find it; a gateway by its exact id; the buyer by name or login.
            $escaped = addcslashes($q, '%_\\');
            $like = $escaped . '%';
            $contains = '%' . $escaped . '%';
            $select->where(static function ($qb) use ($like, $contains, $q): void {
                $qb
                    ->where('transactionId', 'like', $like)
                    ->orWhere('gateway', $q)
                    ->orWhere('user.name', 'like', $contains)
                    ->orWhere('user.login', 'like', $contains);
            });
        }

        $filters = $state->filters();

        self::whereStatus($select, (string) ( $filters['status'] ?? '' ));

        $gateway = (string) ( $filters['gateway'] ?? '' );
        if ($gateway !== '') {
            $select->where('gateway', $gateway);
        }

        $period = (string) ( $filters['period'] ?? '' );
        $days = match ($period) {
            '7d' => 7,
            '30d' => 30,
            '90d' => 90,
            '365d' => 365,
            default => null,
        };
        if ($days !== null) {
            $select->where('createdAt', '>=', ( new DateTimeImmutable() )->modify("-{$days} days"));
        }

        return $select;
    }

    /** @param \Cycle\ORM\Select<PaymentInvoice> $select */
    private static function whereStatus(\Cycle\ORM\Select $select, string $status): void
    {
        if ($status === 'paid') {
            $select->where('isPaid', true);
        }
        if (!in_array($status, ['unpaid', 'review', 'rejected', 'expired'], true)) {
            return;
        }

        $select->where('isPaid', false);
        $now = new DateTimeImmutable();
        $waiting = new Parameter([InvoiceStates::CREATED, InvoiceStates::PENDING]);
        match ($status) {
            'review' => $select->where('status', 'IN', new Parameter([InvoiceStates::REVIEW, InvoiceStates::DECIDING])),
            'rejected' => $select->where('status', InvoiceStates::FAILED),
            'expired' => $select->where(static function ($q) use ($waiting, $now): void {
                $q->where('status', InvoiceStates::EXPIRED)->orWhere(static function ($late) use (
                    $waiting,
                    $now,
                ): void {
                    $late->where('status', 'IN', $waiting)->where('expiresAt', '<=', $now);
                });
            }),
            'unpaid' => $select
                ->where('status', 'IN', $waiting)
                ->where(static function ($q) use ($now): void {
                    $q->where('expiresAt', null)->orWhere('expiresAt', '>', $now);
                }),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function toRow(PaymentInvoice $invoice): array
    {
        $user = $invoice->user ?? null;
        $currency = $invoice->currency->code ?? (string) config('lk.currency_view');

        return [
            'id' => $invoice->id,
            '_href' => (string) url('/admin/payment/invoices/' . $invoice->id),
            'userId' => $user?->id,
            'name' => $user->name ?? '—',
            'login' => $user->login ?? '',
            'avatar' => $user->avatar ?? null,
            'gateway' => $invoice->gateway,
            'transactionId' => $invoice->transactionId,
            // What the payer paid, in the invoice currency (amount is the balance credit).
            'amount' =>
                format_amount($invoice->currency ? $invoice->originalAmount : $invoice->amount) . ' ' . $currency,
            'isPaid' => $invoice->isPaid,
            'createdAt' => isset($invoice->createdAt) ? $invoice->createdAt->format(default_date_format()) : '',
            'paidAt' => $invoice->paidAt?->format(default_date_format()) ?? '',
        ];
    }
}
