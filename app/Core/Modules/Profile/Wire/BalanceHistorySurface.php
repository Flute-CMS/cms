<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Wire;

use Carbon\Carbon;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\BalanceHistory;

/**
 * Profile balance-history table wire surface (paginated, read-only).
 */
final class BalanceHistorySurface extends AbstractProfileTableSurface
{
    public const SURFACE_ID = 'profile.balance-history';

    public function id(): string
    {
        return self::SURFACE_ID;
    }

    protected function view(): string
    {
        return 'flute::components.profile-tabs.edit.balance-history.index';
    }

    public function viewData(PageContext $context): array
    {
        $userId = (string) user()->getCurrentUser()->id;

        $total = (int) BalanceHistory::query()->where('user_id', '=', $userId)->count();
        [$page, $totalPages] = $this->resolvePage($context, $total);

        $rows = BalanceHistory::query()
            ->where('user_id', '=', $userId)
            ->orderBy('id', 'DESC')
            ->limit($this->perPage)
            ->offset(( $page - 1 ) * $this->perPage)
            ->fetchAll();

        return [
            // Native flag for the shared index view; set here so the fragment reload, which renders viewData() directly, also takes the native pager.
            'native' => true,
            'wireSurface' => $this->id(),
            'wireFragment' => $this->fragmentId(),
            'groups' => $this->groupByDate($rows, fn(BalanceHistory $row, Carbon $date) => $this->rowData($row, $date)),
            'currency' => config('lk.currency_view'),
            'page' => $page,
            'totalPages' => $totalPages,
            'total' => $total,
            'rangeFrom' => $total > 0 ? ( ( $page - 1 ) * $this->perPage ) + 1 : 0,
            'rangeTo' => min($page * $this->perPage, $total),
            'hasRows' => $total > 0,
        ];
    }

    private function rowData(BalanceHistory $row, Carbon $date): array
    {
        $amount = (float) $row->amount;

        return [
            'title' => __('profile.edit.balance_history.types.' . $row->type),
            'description' => $row->description ?: __('profile.edit.balance_history.no_description'),
            'amount' => $amount,
            'balanceAfter' => (float) $row->balanceAfter,
            'isCredit' => $amount >= 0,
            'icon' => $this->iconFor($row->type),
            'color' => $this->colorFor($row->type),
            'time' => $date->format('H:i'),
            'date' => $date->format('d.m.Y'),
        ];
    }

    private function iconFor(string $type): string
    {
        return match ($type) {
            BalanceHistory::TYPE_TOPUP => 'sl.linear.round-arrow-up',
            BalanceHistory::TYPE_PURCHASE => 'sl.linear.cart-large-2',
            BalanceHistory::TYPE_REFUND => 'sl.linear.undo-left-round',
            BalanceHistory::TYPE_ADMIN => 'sl.linear.shield-star',
            BalanceHistory::TYPE_TRANSFER => 'sl.linear.transfer-horizontal',
            BalanceHistory::TYPE_CHARGEBACK => 'sl.linear.undo-left',
            default => 'sl.linear.dollar-minimalistic',
        };
    }

    private function colorFor(string $type): string
    {
        return match ($type) {
            BalanceHistory::TYPE_TOPUP => 'success',
            BalanceHistory::TYPE_PURCHASE => 'accent',
            BalanceHistory::TYPE_REFUND, BalanceHistory::TYPE_TRANSFER => 'info',
            BalanceHistory::TYPE_ADMIN => 'warning',
            BalanceHistory::TYPE_CHARGEBACK => 'danger',
            default => 'accent',
        };
    }
}
