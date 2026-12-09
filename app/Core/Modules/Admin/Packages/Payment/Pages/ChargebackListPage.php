<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Pages;

use Flute\Admin\Packages\Payment\Handlers\UnblockPurchasesAction;
use Flute\Admin\Packages\Payment\Queries\ChargebackListQuery;
use Flute\Admin\Support\HubTabs;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\Column;
use Flute\Admin\UI\Table\Filter;
use Flute\Admin\UI\Table\RowAction;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\PaymentInvoice;

/**
 * Sales → Refunds & disputes: every money reversal in plain words; a row opens the invoice page.
 */
final class ChargebackListPage extends Page
{
    private const C = 'admin-payment.chargebacks.';

    public function title(): ?string
    {
        return self::C . 'title';
    }

    public function permission(): string|array|null
    {
        return 'admin.payments';
    }

    public function schema(PageContext $ctx): Schema
    {
        $state = TableState::fromQuery($ctx->all(), 'reversals-table', ['createdAt'], ['type', 'status']);
        $data = ( new ChargebackListQuery() )->paginate($state);
        $blocked = ChargebackListQuery::blockedCount();

        $children = [
            Component::make('page-header', 'reversals-header')->props([
                'title' => 'admin-payment.sales.title',
                'description' => 'admin-payment.sales.description',
                'icon' => 'sl.linear.bill-list',
                'docs' => 'start/payments#invoices',
            ]),
            HubTabs::sales(),
        ];

        if ($blocked > 0) {
            $children[] = Component::make('alert', 'reversals-blocked')
                ->props([
                    'variant' => 'warning',
                    'text' => __(self::C . 'blocked_alert', [':count' => $blocked]),
                ])
                ->child(Component::make('button', 'reversals-blocked-filter')->props([
                    'label' => self::C . 'show_blocked',
                    'variant' => 'secondary',
                    'size' => 'small',
                    'href' => (string) url('/admin/payment/chargebacks?reversals-table_filters[status]=blocked'),
                ]));
        }

        $children[] = Table::make('reversals-table')
            ->columns([
                Column::make('createdAt', self::C . 'table.date')
                    ->sortable()
                    ->view('admin::ui.cells.muted-date'),
                Column::make('type', self::C . 'table.event')->badge(),
                Column::make('user', self::C . 'table.user')->view('admin-payment::player-cell'),
                Column::make('amount', self::C . 'table.amount')->align('right'),
                Column::make('balance', self::C . 'table.balance')->align('right'),
                Column::make('by', self::C . 'table.by'),
                Column::make('status', self::C . 'table.status'),
            ])
            ->filters([
                Filter::choices('type', __(self::C . 'table.event'), [
                    'refund' => __('admin-payment.reversals.type.refund'),
                    'dispute' => __(self::C . 'disputes'),
                ]),
                Filter::choices('status', __(self::C . 'table.status'), [
                    'blocked' => __(self::C . 'status_open'),
                ]),
            ])
            ->searchable(['user', 'transaction'])
            ->state($state)
            ->rows($data['rows'])
            ->total($data['total'])
            ->emptyView('admin-payment::reversals-empty')
            ->rowActions([
                RowAction::make('unblockPurchases', __(self::C . 'unblock'))
                    ->icon('sl.linear.lock-unlocked')
                    ->color('success')
                    ->confirmText(__(self::C . 'unblock_confirm'))
                    ->visibleWhen(static fn(array $row): bool => (bool) $row['blocked']),
            ]);

        return Schema::make($children);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('unblockPurchases')
                ->authorize('admin.payments')
                ->authorizeRecord(
                    static fn(PageContext $c): ?object => PaymentInvoice::findByPK((int) $c->input('id')),
                    'chargebacks.unblock',
                    'admin.payments',
                )
                ->requiresElevation()
                ->handler(UnblockPurchasesAction::class),
        );

        return $registry;
    }
}
