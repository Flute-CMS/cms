<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Surfaces;

use Flute\Admin\Packages\Payment\Handlers\RefundInvoiceAction;
use Flute\Admin\Packages\Payment\Support\ReversalPreview;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Modules\Payments\Gateway\SiteRefund;
use Flute\Core\Modules\Payments\Services\Minor;
use Flute\Core\Modules\Payments\Services\ReversalLedger;

/**
 * 'Refund' modal of a paid invoice: amount in the invoice currency, defaulting to what is left to refund.
 * A per-render nonce is the event id, so a double submit of the same form is applied once.
 */
final class InvoiceRefundSurface implements AdminSurface
{
    public const ID = 'payment.invoice.refund';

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
            ActionDescriptor::make('refund')
                ->authorize('admin.payments')
                ->authorizeRecord(
                    static fn(PageContext $c): ?object => self::invoice($c),
                    'payment-invoices.refund',
                    'admin.payments',
                )
                ->requiresElevation()
                ->handler(RefundInvoiceAction::class),
        );

        return $registry;
    }

    public function resolveRecord(PageContext $context): ?object
    {
        return self::invoice($context);
    }

    public function recordAbility(): ?string
    {
        return 'payment-invoices.refund';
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

        $currency = $invoice->currency->code ?? (string) config('lk.currency_view', '');
        $places = ReversalLedger::places($invoice->currency?->code);
        $left = ReversalPreview::leftMinor($invoice);

        $viaGateway = app(SiteRefund::class)->supports($invoice);

        $form = Form::make('invoice-refund-form')
            ->action((string) url('/admin/ui/action?_surface=' . self::ID . '&_action=refund&id=' . $invoice->id))
            ->method('post')
            ->dirtyGuard(false)
            ->fields([
                Input::make('amount', __('admin-payment.refunds.amount', [':currency' => $currency]))
                    ->type('number')
                    ->required()
                    ->help(__(
                        $viaGateway ? 'admin-payment.refunds.amount_help_gateway' : 'admin-payment.refunds.amount_help',
                        [
                            ':left' => format_amount($left / ( 10 ** $places ), $places) . ' ' . $currency,
                        ],
                    )),
                Input::make('reason', __('admin-payment.refunds.reason')),
                ...(
                    $viaGateway
                        ? [
                            SwitchField::make('via_gateway', __('admin-payment.refunds.via_gateway'))
                                ->value(true)
                                ->help(__('admin-payment.refunds.via_gateway_help')),
                        ]
                        : []
                ),
                Hidden::make('id')->value((string) $invoice->id),
                // One render = one refund event: a double submit of this form is applied once.
                Hidden::make('nonce')->value(bin2hex(random_bytes(8))),
                Component::make('button', 'invoice-refund-submit')->props([
                    'type' => 'submit',
                    'variant' => 'danger',
                    'icon' => 'sl.linear.undo-left',
                    'label' => 'admin-payment.refunds.submit',
                ]),
            ])
            ->rules(['amount' => ['required']])
            ->bind(['amount' => Minor::decimal($left, $places), 'reason' => '', 'via_gateway' => $viaGateway]);

        return AdminUI::renderer()->render(Schema::make([
            Component::make('page-header', self::ID . '-header')->props([
                'title' => __('admin-payment.refunds.title', [':tx' => $invoice->transactionId]),
                'description' => $viaGateway ? 'admin-payment.refunds.gateway_note' : 'admin-payment.refunds.psp_note',
            ]),
            ReversalPreview::refund($invoice),
            $form,
        ]));
    }

    private static function invoice(PageContext $context): ?PaymentInvoice
    {
        $id = (int) $context->input('id');

        return $id > 0 ? PaymentInvoice::findByPK($id) : null;
    }
}
