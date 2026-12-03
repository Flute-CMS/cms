<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Surfaces;

use Flute\Admin\Packages\Payment\Handlers\MarkInvoicePaidAction;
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
 * 'Mark paid' of an open-amount invoice: staff type the amount that actually arrived, in the invoice currency.
 */
final class InvoiceMarkPaidSurface implements AdminSurface
{
    public const ID = 'payment.invoice.mark_paid';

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
        return ( new ActionRegistry() )->register(
            ActionDescriptor::make('markPaid')
                ->authorize('admin.payments')
                ->authorizeRecord(
                    static fn(PageContext $c): ?object => self::invoice($c),
                    'payment-invoices.markPaid',
                    'admin.payments',
                )
                ->requiresElevation()
                ->handler(MarkInvoicePaidAction::class),
        );
    }

    public function resolveRecord(PageContext $context): ?object
    {
        return self::invoice($context);
    }

    public function recordAbility(): ?string
    {
        return 'payment-invoices.markPaid';
    }

    public function recordFallbackPermission(): ?string
    {
        return 'admin.payments';
    }

    public function render(PageContext $context): ?string
    {
        $invoice = self::invoice($context);
        if (!$invoice instanceof PaymentInvoice || $invoice->isPaid) {
            return null;
        }

        $currency = $invoice->currency->code ?? (string) config('lk.currency_view', '');

        return AdminUI::renderer()->render(Schema::make([
            Component::make('page-header', self::ID . '-header')->props([
                'title' => __('admin-payment.open_amount.title', [':tx' => $invoice->transactionId]),
                'description' => 'admin-payment.open_amount.text',
            ]),
            Form::make('invoice-mark-paid-form')
                ->action((string) url('/admin/ui/action?_surface=' . self::ID . '&_action=markPaid&id=' . $invoice->id))
                ->method('post')
                ->dirtyGuard(false)
                ->fields([
                    Input::make('amount', __('admin-payment.open_amount.amount', [':currency' => $currency]))
                        ->placeholder('0.00')
                        ->required(),
                    Hidden::make('id')->value((string) $invoice->id),
                    Component::make('button', 'invoice-mark-paid-submit')->props([
                        'type' => 'submit',
                        'variant' => 'primary',
                        'icon' => 'sl.linear.check-circle',
                        'label' => 'admin-payment.buttons.mark_as_paid',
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
