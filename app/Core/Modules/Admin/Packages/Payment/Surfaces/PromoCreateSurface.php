<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Surfaces;

use Flute\Admin\Packages\Payment\Handlers\SavePromoCodeAction;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;

/**
 * Create-promo-code modal body. The page-level authorize() guards it; the only registered action is the create mutation, so an arbitrary _action reaches no other method.
 */
final class PromoCreateSurface implements AdminSurface
{
    public const ID = 'payment.promo.create';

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
            ActionDescriptor::make('save')->authorize('admin.payments')->handler(SavePromoCodeAction::class),
        );

        return $registry;
    }

    public function resolveRecord(PageContext $context): ?object
    {
        return null;
    }

    public function recordAbility(): ?string
    {
        return null;
    }

    public function recordFallbackPermission(): ?string
    {
        return null;
    }

    public function render(PageContext $context): ?string
    {
        $action = (string) url('/admin/ui/action?_surface=' . self::ID . '&_action=save');

        $heading = Component::make('page-header', self::ID . '-header')->props([
            'title' => __('admin-payment.title.promo_add'),
            'icon' => 'sl.linear.ticket',
        ]);

        return AdminUI::renderer()->render(Schema::make(array_merge(
            [$heading],
            PromoFormBuilder::fields(null, $action),
        )));
    }
}
