<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Pages;

use Flute\Admin\Packages\Payment\Handlers\DeleteInvoiceAction;
use Flute\Admin\Packages\Payment\Handlers\MarkInvoicePaidAction;
use Flute\Admin\Packages\Payment\Handlers\UnblockPurchasesAction;
use Flute\Admin\Packages\Payment\Queries\WebhookEventListQuery;
use Flute\Admin\Packages\Payment\Surfaces\InvoiceChargebackSurface;
use Flute\Admin\Packages\Payment\Surfaces\InvoiceMarkPaidSurface;
use Flute\Admin\Packages\Payment\Surfaces\InvoiceRefundSurface;
use Flute\Admin\Packages\Payment\Surfaces\WebhookEventSurface;
use Flute\Admin\Packages\Payment\Tables\WebhookEventColumns;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\Table;
use Flute\Core\Database\Entities\PaymentChargeback;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\PaymentReversalRecord;
use Flute\Core\Modules\Payments\Gateway\GatewayRegistry;
use Flute\Core\Modules\Payments\Services\ReversalLedger;

/**
 * One invoice as a full page (/admin/payment/invoices/{id}): status, money timeline, who paid and was credited, gateway references.
 * Money actions open modals with a before → after preview and go through the core payment services only.
 */
final class InvoiceViewPage extends Page
{
    public const BODY = 'invoice-view';

    public const HEADER = 'invoice-header';

    public function title(): ?string
    {
        return 'admin-payment.invoice.title_short';
    }

    public function permission(): string|array|null
    {
        return 'admin.payments';
    }

    public function schema(PageContext $ctx): Schema
    {
        $invoice = $this->invoice($ctx);
        $back = Component::make('raw', 'invoice-back')->props([
            'html' => (string) view('admin-payment::back', [
                'url' => (string) url('/admin/payment/invoices'),
                'label' => 'admin-payment.title.invoices',
            ])->toHtml(),
        ]);

        if ($invoice === null) {
            return Schema::make([
                $back,
                Component::make('empty-state', 'invoice-missing')->props([
                    'icon' => 'sl.linear.bill-list',
                    'title' => 'admin-payment.messages.invoice_not_found',
                ]),
            ]);
        }

        $currency = $invoice->currency->code ?? (string) config('lk.currency_view', '');
        $paidMinor = ReversalLedger::paidMinor($invoice);
        $refundedMinor = $invoice->isPaid
            ? ReversalLedger::refundedMinor($invoice->id, ReversalLedger::places($invoice->currency?->code))
            : 0;
        $chargeback = PaymentChargeback::findOne(['invoice_id' => $invoice->id]);
        $reversals = PaymentReversalRecord::query()
            ->where('invoice_id', $invoice->id)
            ->load('actor')
            ->orderBy('id', 'ASC')
            ->fetchAll();

        $canRefund = $invoice->isPaid && $refundedMinor < $paidMinor && !( $chargeback->debited ?? false );
        $canChargeback =
            $invoice->isPaid && ( $chargeback === null || $chargeback->status !== PaymentChargeback::STATUS_LOST );

        $actions = [];
        if (!$invoice->isPaid && GatewayRegistry::opensAmount($invoice->gateway)) {
            $actions[] = $this->modalButton(
                'invoice-mark-paid',
                InvoiceMarkPaidSurface::ID,
                $invoice,
                'admin-payment.buttons.mark_as_paid',
                'sl.linear.check-circle',
            );
        } elseif (!$invoice->isPaid) {
            $actions[] = Component::make('button', 'invoice-mark-paid')->props([
                'label' => 'admin-payment.buttons.mark_as_paid',
                'icon' => 'sl.linear.check-circle',
                'variant' => 'primary',
                'action' => 'markInvoicePaid',
                'rowId' => $invoice->id,
                'confirm' => __('admin-payment.confirms.mark_paid_detail', [
                    ':amount' => format_amount($invoice->amount) . ' ' . config('lk.currency_view', ''),
                    ':name' => $invoice->user->name ?? '—',
                ]),
            ]);
        }
        if ($canRefund) {
            $actions[] = $this->modalButton(
                'invoice-refund',
                InvoiceRefundSurface::ID,
                $invoice,
                'admin-payment.refunds.action',
                'sl.linear.undo-left',
            );
        }
        if ($canChargeback) {
            $actions[] = $this->modalButton(
                'invoice-chargeback',
                InvoiceChargebackSurface::ID,
                $invoice,
                'admin-payment.chargebacks.mark',
                'sl.linear.shield-warning',
            );
        }
        $actions[] = Component::make('raw', 'invoice-more')->props([
            'html' => (string) view('admin::ui.more-menu', [
                // A paid invoice is the credit record refunds and chargebacks count against: it is never deleted.
                'items' => $invoice->isPaid
                    ? []
                    : [[
                        'label' => 'admin-payment.buttons.delete',
                        'icon' => 'sl.linear.trash-bin-trash',
                        'action' => 'deleteInvoice',
                        'rowId' => $invoice->id,
                        'confirm' => 'admin-payment.confirms.delete_invoice',
                        'danger' => true,
                    ]],
                'ask' => ['kind' => 'invoice', 'id' => (string) $invoice->id, 'label' => '#' . $invoice->id],
            ])->render(),
        ]);

        return Schema::make([
            $back,
            Component::make('page-header', self::HEADER)
                ->props([
                    'title' => __('admin-payment.invoice.title', [
                        ':amount' =>
                            format_amount(
                                $paidMinor / ( 10 ** ReversalLedger::places($invoice->currency?->code) ),
                                ReversalLedger::places($invoice->currency?->code),
                            )
                                . ' '
                                . $currency,
                    ]),
                    'description' => '#' . $invoice->id . ' · ' . $invoice->transactionId,
                    'icon' => 'sl.linear.bill-list',
                ])
                ->children($actions),
            // A stack, not a bare raw: fragment reloads find their target by data-flute-component.
            Component::make('stack', self::BODY)
                ->props(['gap' => 'lg'])
                ->children([
                    Component::make('raw', 'invoice-view-body')->props([
                        'html' => (string) view('admin-payment::invoice-view', [
                            'invoice' => $invoice,
                            'currency' => $currency,
                            'balanceUnit' => (string) config('lk.currency_view', ''),
                            'paidMinor' => $paidMinor,
                            'refundedMinor' => $refundedMinor,
                            'reversals' => $reversals,
                            'chargeback' => $chargeback,
                            'gateway' => PaymentGateway::findOne([
                                'adapter' => $invoice->gateway,
                            ]) ?? PaymentGateway::findOne([
                                'name' => $invoice->gateway,
                            ]),
                            'canUnblock' => $chargeback !== null && $chargeback->resolvedAt === null,
                        ])->toHtml(),
                    ]),
                    ...$this->notifications($invoice),
                ]),
        ]);
    }

    /**
     * What the gateway sent about this invoice; nothing when it sent nothing.
     *
     * @return list<Component>
     */
    private function notifications(PaymentInvoice $invoice): array
    {
        $events = ( new WebhookEventListQuery() )->forInvoice((string) $invoice->transactionId);
        if ($events === []) {
            return [];
        }

        return [
            Component::make('card', 'invoice-events')
                ->props(['title' => 'admin-payment.events.of_invoice'])
                ->children([
                    Table::make('invoice-events-table')
                        ->columns(WebhookEventColumns::columns(false))
                        ->rows($events)
                        ->total(count($events))
                        ->footer(false)
                        ->rowSurface(WebhookEventSurface::ID),
                ]),
        ];
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $refresh = static fn(ActionResult $r): ActionResult => $r->reload(self::HEADER)->reload(self::BODY);

        return (new ActionRegistry())
            ->register(
                $this->action(
                    'markInvoicePaid',
                    'payment-invoices.markPaid',
                    new MarkInvoicePaidAction(),
                    $refresh,
                )->requiresElevation(),
            )
            ->register($this->action(
                'deleteInvoice',
                'payment-invoices.delete',
                new DeleteInvoiceAction(),
                static fn(ActionResult $r): ActionResult => $r->location((string) url('/admin/payment/invoices')),
            ))
            ->register(
                $this->action(
                    'unblockPurchases',
                    'chargebacks.unblock',
                    new UnblockPurchasesAction(),
                    $refresh,
                )->requiresElevation(),
            );
    }

    /**
     * Gated on the invoice of the URL; the posted id must be that same invoice.
     *
     * @param callable(PageContext): ActionResult $handler
     * @param callable(ActionResult): ActionResult $after
     */
    private function action(string $name, string $ability, callable $handler, callable $after): ActionDescriptor
    {
        return ActionDescriptor::make($name)
            ->authorize('admin.payments')
            ->authorizeRecord(fn(PageContext $c): ?object => $this->invoice($c), $ability, 'admin.payments')
            ->handler(static function (PageContext $c) use ($handler, $after): ActionResult {
                if ((int) $c->input('id') !== (int) $c->routeParam('id')) {
                    return ActionResult::make()->toast(__('admin-payment.messages.invoice_not_found'), 'error');
                }
                $result = $handler($c);

                return $result->isOk() ? $after($result) : $result;
            });
    }

    private function modalButton(
        string $id,
        string $surface,
        PaymentInvoice $invoice,
        string $label,
        string $icon,
    ): Component {
        return Component::make('raw', $id)->props([
            'html' => (string) view('admin-payment::modal-button', [
                'surface' => $surface,
                'id' => $invoice->id,
                'label' => $label,
                'icon' => $icon,
            ])->toHtml(),
        ]);
    }

    private function invoice(PageContext $ctx): ?PaymentInvoice
    {
        $id = (int) $ctx->routeParam('id', '0');

        return $id > 0 ? PaymentInvoice::findByPK($id) : null;
    }
}
