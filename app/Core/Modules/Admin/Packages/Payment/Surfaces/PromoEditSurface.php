<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Surfaces;

use Flute\Admin\Packages\Payment\Handlers\UpdatePromoCodeAction;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\PromoCode;

/**
 * Edit-promo-code drawer body, record-scoped: the trusted id is resolved and IDOR-gated by the SurfaceController before render.
 */
final class PromoEditSurface implements AdminSurface
{
    public const ID = 'payment.promo.edit';

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can('admin.payments');
    }

    public function actions(PageContext $context): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('update')
                ->authorize('admin.payments')
                ->authorizeRecord(
                    static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0
                        ? PromoCode::findByPK($id)
                        : null,
                    'promo-codes.update',
                    'admin.payments',
                )
                ->handler(UpdatePromoCodeAction::class),
        );

        return $registry;
    }

    public function resolveRecord(PageContext $context): ?object
    {
        $id = (int) $context->input('id');

        return $id > 0 ? PromoCode::findByPK($id) : null;
    }

    public function recordAbility(): ?string
    {
        return 'promo-codes.update';
    }

    public function recordFallbackPermission(): ?string
    {
        return 'admin.payments';
    }

    public function render(PageContext $context): ?string
    {
        $id = (int) $context->input('id');
        $code = $id > 0 ? PromoCode::findByPK($id) : null;
        if ($code === null) {
            return null;
        }

        $action = (string) url('/admin/ui/action?_surface=' . self::ID . '&_action=update&id=' . $code->id);

        $heading = Component::make('page-header', self::ID . '-header')->props([
            'title' => __('admin-payment.title.promo_edit', ['name' => $code->code]),
            'icon' => 'sl.linear.ticket',
        ]);

        return AdminUI::renderer()->render(Schema::make(array_merge(
            [$heading],
            PromoFormBuilder::fields($code, $action),
        )));
    }
}
