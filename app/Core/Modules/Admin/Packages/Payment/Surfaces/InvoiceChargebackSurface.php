<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Surfaces;

use Flute\Admin\Packages\Payment\Handlers\MarkInvoiceChargebackAction;
use Flute\Admin\Packages\Payment\Support\ReversalPreview;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\PaymentInvoice;

/**
 * 'Record a chargeback' modal of a paid invoice: shows the balance before → after and whether it blocks purchases.
 * The core records a lost dispute with a fixed event id per invoice, so a double submit is applied once.
 */
final class InvoiceChargebackSurface implements AdminSurface
{
    public const ID = 'payment.invoice.chargeback';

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
            ActionDescriptor::make('chargeback')
                ->authorize('admin.payments')
                ->authorizeRecord(
                    static fn(PageContext $c): ?object => self::invoice($c),
                    'payment-invoices.chargeback',
                    'admin.payments',
                )
                ->requiresElevation()
                ->handler(MarkInvoiceChargebackAction::class),
        );

        return $registry;
    }

    public function resolveRecord(PageContext $context): ?object
    {
        return self::invoice($context);
    }

    public function recordAbility(): ?string
    {
        return 'payment-invoices.chargeback';
    }

    public function recordFallbackPermission(): ?string
    {
        return 'admin.payments';
    }

    public function render(PageContext $context): ?string
    {
        $invoice = self::invoice($context);
        if (!$invoice instanceof PaymentInvoice || !$invoice->isPaid) {
            return null;
        }

        return AdminUI::renderer()->render(Schema::make([
            Component::make('page-header', self::ID . '-header')->props([
                'title' => __('admin-payment.chargebacks.modal_title', [':tx' => $invoice->transactionId]),
                'description' => 'admin-payment.chargebacks.modal_text',
            ]),
            ReversalPreview::chargeback($invoice),
            Form::make('invoice-chargeback-form')
                ->action((string) url(
                    '/admin/ui/action?_surface=' . self::ID . '&_action=chargeback&id=' . $invoice->id,
                ))
                ->method('post')
                ->dirtyGuard(false)
                ->fields([
                    Input::make('reason', __('admin-payment.refunds.reason'))->placeholder(__(
                        'admin-payment.chargebacks.manual_reason',
                    )),
                    Hidden::make('id')->value((string) $invoice->id),
                    Component::make('button', 'invoice-chargeback-submit')->props([
                        'type' => 'submit',
                        'variant' => 'danger',
                        'icon' => 'sl.linear.shield-warning',
                        'label' => 'admin-payment.chargebacks.submit',
                    ]),
                ]),
        ]));
    }

    private static function invoice(PageContext $context): ?PaymentInvoice
    {
        $id = (int) $context->input('id');

        return $id > 0 ? PaymentInvoice::findByPK($id) : null;
    }
}
