<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Currency\Pages;

use Flute\Admin\Packages\Currency\Handlers\BulkDeleteCurrenciesAction;
use Flute\Admin\Packages\Currency\Handlers\CreateCurrencyAction;
use Flute\Admin\Packages\Currency\Handlers\DeleteCurrencyAction;
use Flute\Admin\Packages\Currency\Handlers\EditCurrencyAction;
use Flute\Admin\Packages\Currency\Handlers\UpdateAllRatesAction;
use Flute\Admin\Packages\Currency\Queries\CurrencyListQuery;
use Flute\Admin\Packages\Currency\Services\CurrencyRateService;
use Flute\Admin\Packages\Currency\Surfaces\CurrencyFormSurface;
use Flute\Admin\Packages\Currency\Tables\CurrencyColumns;
use Flute\Admin\Packages\Currency\Tables\CurrencyFilters;
use Flute\Admin\Packages\MainSettings\Support\SettingsPlacement;
use Flute\Admin\Support\HubTabs;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Home\Setup\SetupChecklist;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\BulkAction;
use Flute\Admin\UI\Table\RowAction;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\Currency;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Modules\Payments\Gateway\GatewayRegistry;

/**
 * Currencies table with search, rate-mode filter, confirm-delete and bulk delete, plus an update-rates command and a lazy create/edit modal.
 */
final class CurrencyListPage extends Page
{
    public function title(): ?string
    {
        return 'admin-currency.title.list';
    }

    public function permission(): string|array|null
    {
        return 'admin.currency.view';
    }

    public function schema(PageContext $ctx): Schema
    {
        $state = TableState::fromQuery(
            $ctx->all(),
            'currencies-table',
            ['code', 'minimum_value', 'exchange_rate', 'id'],
            ['rate_mode'],
        );

        $data = ( new CurrencyListQuery() )->paginate($state);

        $table = Table::make('currencies-table')
            ->columns(CurrencyColumns::columns())
            ->filters(CurrencyFilters::filters())
            ->searchable(['code'])
            ->selectable()
            ->state($state)
            ->rows($data['rows'])
            ->total($data['total'])
            ->emptyView('admin-payment::currencies-empty')
            ->rowActions([
                RowAction::make('editCurrency', __('admin-currency.buttons.edit'))
                    ->icon('sl.linear.pen-2')
                    ->color('primary'),
                RowAction::make('deleteCurrency', __('admin-currency.buttons.delete'))
                    ->icon('sl.linear.trash-bin-trash')
                    ->color('danger')
                    ->confirmText(__('admin-currency.confirms.delete_currency')),
            ])
            ->bulkActions([
                BulkAction::make('bulkDeleteCurrencies', __('def.delete'))
                    ->icon('sl.linear.trash-bin-trash')
                    ->color('danger')
                    ->confirmText(__('admin.confirms.delete_selected')),
            ])
            ->rowSurface(CurrencyFormSurface::ID)
            ->prop('rowSurfaceType', 'modal');

        $header = Component::make('page-header', 'currencies-header')
            ->props([
                'title' => 'admin-payment.accept.title',
                'description' => 'admin-payment.accept.description',
                'icon' => 'sl.linear.card',
                'docs' => 'start/payments',
            ])
            ->children([
                Component::make('button', 'currencies-update-rates')->props([
                    'label' => 'admin-currency.buttons.update_rates',
                    'icon' => 'sl.linear.refresh',
                    'variant' => 'secondary',
                    'action' => 'updateAllRates',
                    'confirm' => 'admin-currency.buttons.update_rates_hint',
                ]),
                Component::make('button', 'currencies-create')->props([
                    'label' => 'admin-currency.buttons.add',
                    'icon' => 'sl.linear.add-circle',
                    'variant' => 'primary',
                    'action' => 'createCurrency',
                ]),
            ]);

        return Schema::make([$header, HubTabs::acceptPayments(), ...$this->setupAlert($ctx), $table]);
    }

    /**
     * One banner for what keeps players from paying or keeps market rates wrong, worst first.
     *
     * @return list<Component>
     */
    private function setupAlert(PageContext $ctx): array
    {
        $currencies = [...Currency::findAll()];
        if ($currencies === []) {
            return [];
        }

        $props = null;
        $button = null;
        $ready = SetupChecklist::paymentsReady();
        $gateway = $ready ? null : $this->firstWorkingGateway();
        if ($gateway !== null) {
            $props = [
                'variant' => 'danger',
                'title' => 'admin-currency.setup.unbound_title',
                'text' => __('admin-currency.setup.unbound_text'),
            ];
            $button = $ctx->can('admin.payments')
                ? ['admin-currency.setup.bind', (string) url('/admin/payment/gateways/' . $gateway->id)]
                : null;
        } elseif ($ready && !config('lk.currency_select', true) && !$this->hasEnabledGateway($currencies[0])) {
            $props = [
                'variant' => 'warning',
                'title' => 'admin-currency.setup.first_title',
                'text' => __('admin-currency.setup.first_text', [':code' => (string) $currencies[0]->code]),
            ];
            $button = $ctx->can('admin.system')
                ? ['admin-currency.setup.first_button', SettingsPlacement::urlOf('billing') . '~currency_select']
                : null;
        }

        if (CurrencyRateService::anchor() === null) {
            $props ??= ['variant' => 'warning', 'title' => 'admin-currency.setup.no_anchor_title', 'text' => ''];
            $props['text'] = trim($props['text'] . ' ' . __('admin-currency.setup.no_anchor'));
        }

        if ($props === null) {
            return [];
        }

        $alert = Component::make('alert', 'currencies-setup')->props($props);
        if ($button !== null) {
            $alert->child(Component::make('button', 'currencies-setup-open')->props([
                'label' => $button[0],
                'variant' => 'secondary',
                'href' => $button[1],
            ]));
        }

        return [$alert];
    }

    private function firstWorkingGateway(): ?PaymentGateway
    {
        $drivers = app(GatewayRegistry::class);
        foreach (PaymentGateway::query()->where('enabled', true)->orderBy('id')->fetchAll() as $gateway) {
            if ($drivers->has($gateway->adapter)) {
                return $gateway;
            }
        }

        return null;
    }

    private function hasEnabledGateway(Currency $currency): bool
    {
        foreach ($currency->paymentGateways as $gateway) {
            if ($gateway->enabled) {
                return true;
            }
        }

        return false;
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('createCurrency')->authorize('admin.currency')->handler(CreateCurrencyAction::class),
        );

        $registry->register(
            ActionDescriptor::make('editCurrency')
                ->authorize('admin.currency')
                ->authorizeRecord(
                    static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0
                        ? Currency::findByPK($id)
                        : null,
                    'currency.update',
                    'admin.currency',
                )
                ->handler(EditCurrencyAction::class),
        );

        $registry->register(
            ActionDescriptor::make('deleteCurrency')
                ->authorize('admin.currency')
                ->authorizeRecord(
                    static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0
                        ? Currency::findByPK($id)
                        : null,
                    'currency.delete',
                    'admin.currency',
                )
                ->handler(DeleteCurrencyAction::class),
        );

        // Bulk authorizes each id individually inside the handler.
        $registry->register(
            ActionDescriptor::make('bulkDeleteCurrencies')
                ->authorize('admin.currency')
                ->handler(BulkDeleteCurrenciesAction::class),
        );

        $registry->register(
            ActionDescriptor::make('updateAllRates')->authorize('admin.currency')->handler(UpdateAllRatesAction::class),
        );

        return $registry;
    }
}
