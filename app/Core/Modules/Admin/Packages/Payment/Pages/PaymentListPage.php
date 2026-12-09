<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Pages;

use Flute\Admin\Packages\Payment\Handlers\BulkDeleteGatewaysAction;
use Flute\Admin\Packages\Payment\Handlers\BulkDisableGatewaysAction;
use Flute\Admin\Packages\Payment\Handlers\BulkEnableGatewaysAction;
use Flute\Admin\Packages\Payment\Handlers\DeleteGatewayAction;
use Flute\Admin\Packages\Payment\Handlers\SaveGatewayOrderAction;
use Flute\Admin\Packages\Payment\Handlers\ToggleGatewayAction;
use Flute\Admin\Packages\Payment\Queries\GatewayListQuery;
use Flute\Admin\Packages\Payment\Support\PaymentProviders;
use Flute\Admin\Packages\Payment\Tables\GatewayColumns;
use Flute\Admin\Packages\Payment\Tables\GatewayFilters;
use Flute\Admin\Support\HubTabs;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\BulkAction;
use Flute\Admin\UI\Table\RowAction;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Modules\Payments\Gateway\GatewayRegistry;

/**
 * Accept payments → Payment methods: the connected providers; a row opens the method's own page.
 */
final class PaymentListPage extends Page
{
    public function title(): ?string
    {
        return 'admin-payment.accept.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.payments';
    }

    public function schema(PageContext $ctx): Schema
    {
        $state = TableState::fromQuery($ctx->all(), 'gateways-table', ['identity', 'createdAt'], ['status']);
        $working = static fn(array $row): bool => empty($row['driverMissing']);
        $rows = ( new GatewayListQuery() )->all($state);
        $missing = count(array_filter($rows, static fn(array $row): bool => $row['driverMissing']));

        $table = Table::make('gateways-table')
            ->cardView('admin-payment::gateway-card')
            ->columns(GatewayColumns::columns())
            ->filters(GatewayFilters::filters())
            ->searchable(['name', 'adapter'])
            ->selectable()
            ->state($state)
            ->rows($rows)
            ->total(count($rows))
            ->footer(false)
            ->emptyView('admin-payment::gateways-empty')
            ->rowActions([
                RowAction::make('toggleGateway', __('admin-payment.buttons.toggle'))
                    ->icon('sl.linear.power')
                    ->color('warning')
                    ->visibleWhen($working),
                RowAction::make('deleteGateway', __('admin-payment.buttons.delete'))
                    ->icon('sl.linear.trash-bin-trash')
                    ->color('danger')
                    ->confirmText(__('admin-payment.confirms.delete_gateway')),
            ])
            ->bulkActions([
                BulkAction::make('bulkEnableGateways', __('admin.bulk.enable_selected'))
                    ->icon('sl.linear.play')
                    ->color('success'),
                BulkAction::make('bulkDisableGateways', __('admin.bulk.disable_selected'))
                    ->icon('sl.linear.power')
                    ->color('warning'),
                BulkAction::make('bulkDeleteGateways', __('admin.bulk.delete_selected'))
                    ->icon('sl.linear.trash-bin-trash')
                    ->color('danger')
                    ->confirmText(__('admin.confirms.delete_selected')),
            ]);

        // Methods whose module is gone sit apart, below the working ones.
        if ($missing > 0) {
            $table->groupBy(
                'group',
                [
                    ...(
                        $missing < count($rows)
                            ? [['key' => GatewayListQuery::READY, 'label' => __('admin-payment.groups.ready')]]
                            : []
                    ),
                    [
                        'key' => GatewayListQuery::MISSING,
                        'label' => __('admin-payment.groups.missing'),
                        'meta' => __('admin-payment.groups.missing_hint'),
                    ],
                ],
                null,
            );
        }

        return Schema::make([
            Component::make('page-header', 'payment-header')
                ->props([
                    'title' => 'admin-payment.accept.title',
                    'description' => 'admin-payment.accept.description',
                    'icon' => 'sl.linear.card',
                    'docs' => 'start/payments#gateway',
                ])
                // Nothing connected yet: the empty state carries the connect button, the header would only repeat it.
                ->children(
                    $rows === [] && !$state->hasSearch() && array_filter($state->filters()) === []
                        ? []
                        : [Component::make('button', 'gateway-create')->props([
                            'label' => 'admin-payment.buttons.connect',
                            'icon' => 'sl.linear.add-circle',
                            'variant' => 'primary',
                            'href' => (string) url('/admin/payment/gateways/add'),
                        ])],
                ),
            HubTabs::acceptPayments(),
            ...$this->hiddenAlert($ctx, $rows),
            $table,
            ...$this->windowOrder(),
        ]);
    }

    /**
     * Enabled methods without a currency never reach the top-up window.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<Component>
     */
    private function hiddenAlert(PageContext $ctx, array $rows): array
    {
        $hidden = array_values(array_filter(
            $rows,
            static fn(array $row): bool => !empty($row['enabled']) && !empty($row['noCurrency']),
        ));
        if ($hidden === []) {
            return [];
        }

        $alert = Component::make('alert', 'gateways-no-currency')->props([
            'variant' => 'warning',
            'title' => __('admin-payment.no_currency.title', [':count' => count($hidden)]),
            'text' => 'admin-payment.no_currency.text',
        ]);
        if ($ctx->can('admin.payments')) {
            $alert->child(Component::make('button', 'gateways-no-currency-open')->props([
                'label' => 'admin-payment.no_currency.button',
                'variant' => 'secondary',
                'href' => (string) $hidden[0]['url'],
            ]));
        }

        return [$alert];
    }

    /**
     * Order of the enabled methods in the top-up window, used when the billing order setting is manual.
     *
     * @return list<Component>
     */
    private function windowOrder(): array
    {
        $enabled = PaymentGateway::query()->where('enabled', true)->orderBy('position')->orderBy('id')->fetchAll();
        if (count($enabled) < 2) {
            return [];
        }

        return [
            Component::make('card', 'gateways-order-card')
                ->props([
                    'title' => 'admin-payment.order.title',
                    'description' => config('lk.methods_order', 'site') === 'site'
                        ? 'admin-payment.order.description'
                        : 'admin-payment.order.description_off',
                ])
                ->children([
                    Component::make('sortable-tree', 'gateways-order')->props([
                        'items' => array_map(static function (PaymentGateway $gateway): array {
                            $provider = app(GatewayRegistry::class)->has($gateway->adapter)
                                ? PaymentProviders::driverName($gateway->adapter)
                                : (string) __('admin-payment.groups.missing');

                            return [
                                'id' => (string) $gateway->id,
                                'label' => $gateway->name,
                                'icon' => 'sl.linear.card',
                                'meta' => mb_strtolower($provider) !== mb_strtolower($gateway->name) ? $provider : '',
                            ];
                        }, $enabled),
                        'saveUrl' => url('/admin/payment/gateways') . '?_action=saveGatewayOrder',
                        'maxLevels' => 1,
                    ]),
                ]),
        ];
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        $gatewayResolver = static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0
            ? PaymentGateway::findByPK($id)
            : null;

        $registry->register(
            ActionDescriptor::make('toggleGateway')
                ->authorize('admin.payments')
                ->authorizeRecord($gatewayResolver, 'payment-gateways.toggle', 'admin.payments')
                ->handler(ToggleGatewayAction::class),
        );
        $registry->register(
            ActionDescriptor::make('deleteGateway')
                ->authorize('admin.payments')
                ->authorizeRecord($gatewayResolver, 'payment-gateways.delete', 'admin.payments')
                ->handler(DeleteGatewayAction::class),
        );
        $registry->register(
            ActionDescriptor::make('bulkEnableGateways')
                ->authorize('admin.payments')
                ->handler(BulkEnableGatewaysAction::class),
        );
        $registry->register(
            ActionDescriptor::make('bulkDisableGateways')
                ->authorize('admin.payments')
                ->handler(BulkDisableGatewaysAction::class),
        );
        $registry->register(
            ActionDescriptor::make('bulkDeleteGateways')
                ->authorize('admin.payments')
                ->handler(BulkDeleteGatewaysAction::class),
        );

        $registry->register(
            ActionDescriptor::make('saveGatewayOrder')
                ->authorize('admin.payments')
                ->handler(SaveGatewayOrderAction::class),
        );

        return $registry;
    }
}
