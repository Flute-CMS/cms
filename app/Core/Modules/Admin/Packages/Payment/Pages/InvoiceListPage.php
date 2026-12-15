<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Pages;

use Flute\Admin\Packages\Payment\Handlers\BulkDeleteInvoicesAction;
use Flute\Admin\Packages\Payment\Handlers\BulkMarkInvoicesPaidAction;
use Flute\Admin\Packages\Payment\Handlers\DeleteInvoiceAction;
use Flute\Admin\Packages\Payment\Queries\InvoiceListQuery;
use Flute\Admin\Packages\Payment\Tables\InvoiceColumns;
use Flute\Admin\Packages\Payment\Tables\InvoiceFilters;
use Flute\Admin\Support\HubTabs;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\ChartPeriod;
use Flute\Admin\UI\Table\BulkAction;
use Flute\Admin\UI\Table\RowAction;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\PaymentInvoice;

/**
 * Sales → Invoices. A row opens the invoice page, where the money actions live.
 */
final class InvoiceListPage extends Page
{
    public function title(): ?string
    {
        return 'admin-payment.sales.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.payments';
    }

    public function schema(PageContext $ctx): Schema
    {
        $state = TableState::fromQuery(
            $ctx->all(),
            'invoices-table',
            ['buyer', 'gateway', 'amount', 'isPaid', 'createdAt'],
            ['status', 'gateway', 'period'],
        );
        $data = ( new InvoiceListQuery() )->paginate($state);

        return Schema::make([
            Component::make('page-header', 'sales-header')->props([
                'title' => 'admin-payment.sales.title',
                'description' => 'admin-payment.sales.description',
                'icon' => 'sl.linear.bill-list',
                'docs' => 'start/payments#invoices',
            ]),
            HubTabs::sales(),
            ...self::noGatewayAlert(),
            $this->trends($state),
            Table::make('invoices-table')
                ->columns(InvoiceColumns::columns())
                ->filters(InvoiceFilters::filters())
                ->searchable(['buyer', 'gateway', 'transactionId'])
                ->prop('searchPlaceholder', 'admin-payment.sales.search')
                ->selectable()
                ->state($state)
                ->rows($data['rows'])
                ->total($data['total'])
                ->emptyView('admin-payment::invoices-empty')
                ->rowActions([
                    RowAction::make('openInvoice', __('def.open'))->icon('sl.linear.eye'),
                    RowAction::make('deleteInvoice', __('admin-payment.buttons.delete'))
                        ->icon('sl.linear.trash-bin-trash')
                        ->color('danger')
                        ->confirmText(__('admin-payment.confirms.delete_invoice'))
                        ->visibleWhen(static fn(array $row): bool => !( $row['isPaid'] ?? false )),
                    RowAction::askAi('invoice', 'name'),
                ])
                ->bulkActions([
                    BulkAction::make('bulkMarkInvoicesPaid', __('admin-payment.buttons.mark_as_paid'))
                        ->icon('sl.linear.check-circle')
                        ->color('success')
                        ->confirmText(__('admin-payment.confirms.bulk_mark_paid')),
                    BulkAction::make('bulkDeleteInvoices', __('admin.bulk.delete_selected'))
                        ->icon('sl.linear.trash-bin-trash')
                        ->color('danger')
                        ->confirmText(__('admin.confirms.delete_selected')),
                ]),
        ]);
    }

    /** @return list<Component> */
    private static function noGatewayAlert(): array
    {
        if (payments()->getAllGateways() !== []) {
            return [];
        }

        return [
            Component::make('alert', 'sales-no-gateway')
                ->props(['variant' => 'warning', 'text' => __('admin-payment.sales.no_gateway')])
                ->child(Component::make('button', 'sales-no-gateway-connect')->props([
                    'label' => 'admin-payment.buttons.connect',
                    'variant' => 'secondary',
                    'size' => 'small',
                    'href' => (string) url('/admin/payment/gateways/add'),
                ])),
        ];
    }

    /** The stat strip follows the table's period and gateway; a period without a chart preset stays on 30 days and says so. */
    private function trends(TableState $state): Component
    {
        $filters = $state->filters();
        $period = (string) ( $filters['period'] ?? '' );
        $period = in_array($period, ChartPeriod::PRESETS, true) ? $period : '30d';
        $gateway = (string) ( $filters['gateway'] ?? '' );
        $params = $gateway !== '' ? ['gateway' => $gateway] : [];
        $money = ['maximumFractionDigits' => 2];

        return Component::make('spark-strip', 'sales-trends')->props([
            'follows' => 'invoices-table',
            'items' => [
                [
                    'label' => 'admin.chart.metrics.revenue',
                    'source' => 'payments.revenue',
                    'period' => $period,
                    'params' => $params,
                    'format' => $money,
                ],
                [
                    'label' => 'admin.chart.metrics.paid',
                    'source' => 'payments.paid',
                    'period' => $period,
                    'params' => $params,
                ],
                [
                    'label' => 'admin.chart.metrics.avg',
                    'source' => 'payments.avg_check',
                    'period' => $period,
                    'params' => $params,
                    'agg' => 'avg',
                    'format' => $money,
                ],
            ],
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('deleteInvoice')
                ->authorize('admin.payments')
                ->authorizeRecord(
                    static fn(PageContext $c): ?object => PaymentInvoice::findByPK((int) $c->input('id')),
                    'payment-invoices.delete',
                    'admin.payments',
                )
                ->handler(DeleteInvoiceAction::class),
        );
        $registry->register(ActionDescriptor::make('openInvoice')
            ->authorize('admin.payments')
            ->handler(static fn(PageContext $c): ActionResult => ActionResult::make()->location((string) url('/admin/payment/invoices/'
            . (int) $c->input('id')))));
        $registry->register(
            ActionDescriptor::make('bulkMarkInvoicesPaid')
                ->authorize('admin.payments')
                ->requiresElevation()
                ->handler(BulkMarkInvoicesPaidAction::class),
        );
        $registry->register(
            ActionDescriptor::make('bulkDeleteInvoices')
                ->authorize('admin.payments')
                ->handler(BulkDeleteInvoicesAction::class),
        );

        return $registry;
    }
}
