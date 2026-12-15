<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Pages;

use Flute\Admin\Packages\Payment\Handlers\BulkDeletePromoCodesAction;
use Flute\Admin\Packages\Payment\Handlers\DeletePromoCodeAction;
use Flute\Admin\Packages\Payment\Handlers\OpenCreatePromoCodeAction;
use Flute\Admin\Packages\Payment\Handlers\OpenEditPromoCodeAction;
use Flute\Admin\Packages\Payment\Queries\PromoCodeListQuery;
use Flute\Admin\Packages\Payment\Surfaces\PromoCreateSurface;
use Flute\Admin\Packages\Payment\Surfaces\PromoEditSurface;
use Flute\Admin\Packages\Payment\Tables\PromoColumns;
use Flute\Admin\Packages\Payment\Tables\PromoFilters;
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
use Flute\Core\Database\Entities\PromoCode;

/** Sales → Promo codes: list + a create/edit modal (limits and expiry under "More options"). */
final class PromoListPage extends Page
{
    public function title(): ?string
    {
        return 'admin-payment.title.promo_codes';
    }

    public function permission(): string|array|null
    {
        return 'admin.payments';
    }

    public function schema(PageContext $ctx): Schema
    {
        $state = TableState::fromQuery($ctx->all(), 'promo-table', ['code', 'createdAt', 'expiresAt'], ['type']);
        $data = ( new PromoCodeListQuery() )->paginate($state);

        return Schema::make([
            Component::make('page-header', 'sales-header')
                ->props([
                    'title' => 'admin-payment.title.promo_codes',
                    'description' => 'admin-payment.title.promo_codes_description',
                    'icon' => 'sl.linear.ticket-sale',
                    'docs' => 'start/payments#promo-codes',
                ])
                ->children([
                    Component::make('button', 'promo-create')->props([
                        'label' => 'admin-payment.buttons.add_promo',
                        'icon' => 'sl.linear.add-circle',
                        'variant' => 'primary',
                        'surface' => PromoCreateSurface::ID,
                        'surfaceParams' => ['width' => 'md'],
                    ]),
                ]),
            Table::make('promo-table')
                ->columns(PromoColumns::columns())
                ->filters(PromoFilters::filters())
                ->searchable(['code'])
                ->selectable()
                ->state($state)
                ->rows($data['rows'])
                ->total($data['total'])
                ->emptyView('admin-payment::promo-empty')
                ->rowActions([
                    RowAction::make('openEditPromoCode', __('admin-payment.buttons.edit'))
                        ->icon('sl.linear.pen')
                        ->color('primary'),
                    RowAction::make('deletePromoCode', __('admin-payment.buttons.delete'))
                        ->icon('sl.linear.trash-bin-trash')
                        ->color('danger')
                        ->confirmText(__('admin-payment.confirms.delete_promo'))
                        ->confirmUsing(static fn(array $row): string => __('admin-payment.confirms.delete_promo_named', [
                            ':code' => (string) $row['code'],
                        ])),
                ])
                ->bulkActions([
                    BulkAction::make('bulkDeletePromoCodes', __('admin.bulk.delete_selected'))
                        ->icon('sl.linear.trash-bin-trash')
                        ->color('danger')
                        ->confirmText(__('admin.confirms.delete_selected')),
                ])
                ->rowSurface(PromoEditSurface::ID)
                ->prop('rowSurfaceType', 'modal'),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        $promoResolver = static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0
            ? PromoCode::findByPK($id)
            : null;

        $registry->register(
            ActionDescriptor::make('openCreatePromoCode')
                ->authorize('admin.payments')
                ->handler(OpenCreatePromoCodeAction::class),
        );
        $registry->register(
            ActionDescriptor::make('openEditPromoCode')
                ->authorize('admin.payments')
                ->authorizeRecord($promoResolver, 'promo-codes.update', 'admin.payments')
                ->handler(OpenEditPromoCodeAction::class),
        );
        $registry->register(
            ActionDescriptor::make('deletePromoCode')
                ->authorize('admin.payments')
                ->authorizeRecord($promoResolver, 'promo-codes.delete', 'admin.payments')
                ->handler(DeletePromoCodeAction::class),
        );
        $registry->register(
            ActionDescriptor::make('bulkDeletePromoCodes')
                ->authorize('admin.payments')
                ->handler(BulkDeletePromoCodesAction::class),
        );

        return $registry;
    }
}
