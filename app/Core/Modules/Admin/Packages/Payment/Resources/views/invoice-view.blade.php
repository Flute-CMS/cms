@php
    /** @var \Flute\Core\Database\Entities\PaymentInvoice $invoice */
    /** @var string $currency invoice currency code */
    /** @var string $balanceUnit site balance unit */
    /** @var int $paidMinor */
    /** @var int $refundedMinor */
    /** @var list<\Flute\Core\Database\Entities\PaymentReversalRecord> $reversals */
    /** @var \Flute\Core\Database\Entities\PaymentChargeback|null $chargeback */
    /** @var \Flute\Core\Database\Entities\PaymentGateway|null $gateway */
    /** @var bool $canUnblock */
    $fmt = default_date_format();
    $money = fn (float $v, string $unit) => number_format($v, 2, '.', ' ') . ' ' . $unit;
    $ledgerPlaces = \Flute\Core\Modules\Payments\Services\ReversalLedger::places($invoice->currency?->code);
    $ledgerMoney = fn (int $minor, ?int $places = null) => \Flute\Core\Modules\Payments\Services\ReversalLedger::shown($minor, $places ?? $ledgerPlaces) . ' ' . $currency;
    $user = $invoice->user ?? null;
    $payer = $invoice->payer ?? null;
    $playerUrl = fn ($u) => url(route('admin.players.user', ['user' => $u->id]));
    $reversalLabel = [
        'refund' => 'admin-payment.invoice.event.refund',
        'dispute_opened' => 'admin-payment.invoice.event.dispute_opened',
        'dispute_won' => 'admin-payment.invoice.event.dispute_won',
        'dispute_lost' => 'admin-payment.invoice.event.dispute_lost',
    ];
    $status = !$invoice->isPaid ? \Flute\Admin\Packages\Payment\Support\InvoiceStatus::of($invoice, [])
        : ($chargeback && $chargeback->status === 'lost' ? 'charged_back'
        : ($chargeback && $chargeback->status === 'opened' ? 'disputed'
        : ($refundedMinor >= $paidMinor && $refundedMinor > 0 ? 'refunded'
        : ($refundedMinor > 0 ? 'partially_refunded' : 'paid'))));
    $rejectReason = $status === 'rejected' ? (string) ($invoice->getAdditional()['review']['reason'] ?? '') : '';
    $tone = \Flute\Admin\Packages\Payment\Support\InvoiceStatus::tone($status);
@endphp
<div class="pay-invoice">
    <div class="pay-invoice__main">
        <section class="flute-ui-card">
            <div class="flute-ui-card__header">
                <x-icon path="sl.linear.history" />
                <h3 class="flute-ui-card__title">{{ __('admin-payment.invoice.timeline') }}</h3>
                <span class="flute-badge flute-badge--{{ $tone }} pay-invoice__status">{{ __('admin-payment.status.' . $status) }}</span>
            </div>
            <div class="flute-ui-card__body">
                <ol class="pay-timeline">
                    <li class="pay-timeline__item">
                        <span class="pay-timeline__dot"></span>
                        <div class="pay-timeline__text">
                            <span class="pay-timeline__title">{{ __('admin-payment.invoice.event.created') }}</span>
                            <span class="pay-timeline__meta">{{ $invoice->createdAt->format($fmt) }} · {{ $gateway?->name ?? $invoice->gateway }}</span>
                        </div>
                    </li>
                    @if($invoice->isPaid)
                        <li class="pay-timeline__item is-success">
                            <span class="pay-timeline__dot"></span>
                            <div class="pay-timeline__text">
                                <span class="pay-timeline__title">{{ __('admin-payment.invoice.event.paid', [':amount' => '+' . $money($invoice->amount, $balanceUnit)]) }}</span>
                                <span class="pay-timeline__meta">{{ $invoice->paidAt?->format($fmt) ?? '—' }}</span>
                            </div>
                        </li>
                    @else
                        <li class="pay-timeline__item {{ $status === 'rejected' ? 'is-danger' : 'is-pending' }}">
                            <span class="pay-timeline__dot"></span>
                            <div class="pay-timeline__text">
                                <span class="pay-timeline__title">{{ __($status === 'unpaid' ? 'admin-payment.invoice.event.waiting' : 'admin-payment.status.' . $status) }}</span>
                                <span class="pay-timeline__meta">{{ $rejectReason !== '' ? $rejectReason : __('admin-payment.invoice.event.waiting_hint') }}</span>
                            </div>
                        </li>
                    @endif
                    @foreach($reversals as $r)
                        <li class="pay-timeline__item {{ $r->type === 'dispute_won' ? 'is-success' : 'is-danger' }}">
                            <span class="pay-timeline__dot"></span>
                            <div class="pay-timeline__text">
                                <span class="pay-timeline__title">
                                    {{ __($reversalLabel[$r->type] ?? $r->type, [':amount' => $r->gatewayAmountMinor !== null ? $ledgerMoney($r->gatewayAmountMinor, $r->gatewayAmountPlaces ?? 2) : '']) }}
                                    @if($r->balanceDelta != 0)
                                        <span class="pay-timeline__delta">{{ ($r->balanceDelta > 0 ? '+' : '') . $money($r->balanceDelta, $balanceUnit) }}</span>
                                    @endif
                                </span>
                                <span class="pay-timeline__meta">
                                    {{ $r->createdAt->format($fmt) }} ·
                                    {{ $r->actor ? __('admin-payment.invoice.by', [':name' => $r->actor->name]) : __('admin-payment.invoice.by_provider') }}
                                    @if($r->reason !== '') · {{ $r->reason }}@endif
                                </span>
                            </div>
                        </li>
                    @endforeach
                </ol>
                @if($canUnblock)
                    <div class="flute-alert flute-alert--warning" role="alert">
                        <span class="flute-alert__icon"><x-icon path="sl.linear.lock" /></span>
                        <div class="flute-alert__body">
                            <p class="flute-alert__text">{{ __('admin-payment.invoice.blocked', [':balance' => $money((float) ($user?->balance ?? 0), $balanceUnit)]) }}</p>
                        </div>
                        <div class="flute-alert__actions">
                            <button type="button" class="flute-ui-button flute-ui-button--secondary flute-ui-button--small"
                                data-flute-action="unblockPurchases" data-row-id="{{ $invoice->id }}"
                                data-confirm="{{ __('admin-payment.chargebacks.unblock_confirm') }}">
                                <x-icon path="sl.linear.lock-unlocked" />
                                <span>{{ __('admin-payment.chargebacks.unblock') }}</span>
                            </button>
                        </div>
                    </div>
                @endif
            </div>
        </section>

        <section class="flute-ui-card">
            <div class="flute-ui-card__header">
                <x-icon path="sl.linear.card" />
                <h3 class="flute-ui-card__title">{{ __('admin-payment.invoice.payment') }}</h3>
            </div>
            <div class="flute-ui-card__body">
                <dl class="flute-facts flute-facts--split">
                    <div class="flute-facts__row"><dt class="flute-facts__label">{{ __('admin-payment.invoice.item') }}</dt><dd class="flute-facts__value">{{ __('admin-payment.invoice.item_topup') }}</dd></div>
                    <div class="flute-facts__row"><dt class="flute-facts__label">{{ __($invoice->isPaid ? 'admin-payment.invoice.paid_amount' : 'admin-payment.table.amount') }}</dt><dd class="flute-facts__value">{{ $ledgerMoney($paidMinor) }}</dd></div>
                    @if($invoice->isPaid)
                        <div class="flute-facts__row"><dt class="flute-facts__label">{{ __('admin-payment.invoice.credited') }}</dt><dd class="flute-facts__value">{{ $money($invoice->amount, $balanceUnit) }}</dd></div>
                    @endif
                    @if($refundedMinor > 0)
                        <div class="flute-facts__row"><dt class="flute-facts__label">{{ __('admin-payment.invoice.refunded') }}</dt><dd class="flute-facts__value">{{ $ledgerMoney($refundedMinor) }}</dd></div>
                    @endif
                    <div class="flute-facts__row"><dt class="flute-facts__label">{{ __('admin-payment.table.promo') }}</dt><dd class="flute-facts__value">{{ $invoice->promoCode?->code ?? '—' }}</dd></div>
                    <div class="flute-facts__row">
                        <dt class="flute-facts__label">{{ __('admin-payment.table.payment_system') }}</dt>
                        <dd class="flute-facts__value">
                            @if($gateway)
                                <a class="pay-link" href="{{ url('/admin/payment/gateways/' . $gateway->id) }}">{{ $gateway->name }}</a>
                            @else
                                {{ $invoice->gateway }}
                            @endif
                        </dd>
                    </div>
                    <div class="flute-facts__row">
                        <dt class="flute-facts__label">{{ __('admin-payment.table.transaction_id') }}</dt>
                        <dd class="flute-facts__value">
                            <span class="flute-facts__text pay-mono">{{ $invoice->transactionId }}</span>
                            <button type="button" class="flute-facts__copy" data-flute-copy="{{ $invoice->transactionId }}" data-tooltip="{{ __('def.copy') }}" aria-label="{{ __('def.copy') }}"><x-icon path="sl.linear.copy" /></button>
                        </dd>
                    </div>
                    <div class="flute-facts__row"><dt class="flute-facts__label">{{ __('admin-payment.table.created') }}</dt><dd class="flute-facts__value">{{ $invoice->createdAt->format($fmt) }}</dd></div>
                    <div class="flute-facts__row"><dt class="flute-facts__label">{{ __('admin-payment.table.paid_at') }}</dt><dd class="flute-facts__value">{{ $invoice->paidAt?->format($fmt) ?? '—' }}</dd></div>
                </dl>
            </div>
        </section>
    </div>

    <aside class="pay-invoice__side">
        <section class="flute-ui-card">
            <div class="flute-ui-card__header">
                <x-icon path="sl.linear.user" />
                <h3 class="flute-ui-card__title">{{ __('admin-payment.invoice.customer') }}</h3>
            </div>
            <div class="flute-ui-card__body">
                @if($user)
                    <a class="pay-person" href="{{ $playerUrl($user) }}">
                        @if($user->avatar)
                            <img class="pay-person__avatar" src="{{ url((string) $user->avatar) }}" alt="" loading="lazy">
                        @else
                            <span class="pay-person__avatar pay-person__avatar--initial">{{ mb_strtoupper(mb_substr((string) $user->name, 0, 1)) }}</span>
                        @endif
                        <span class="pay-person__text">
                            <span class="pay-person__name">{{ $user->name }}</span>
                            <span class="pay-person__meta">{{ __('admin-payment.invoice.balance_now', [':balance' => $money((float) $user->balance, $balanceUnit)]) }}</span>
                        </span>
                        <x-icon path="sl.linear.alt-arrow-right" class="pay-person__go" />
                    </a>
                @endif
                <dl class="flute-facts">
                    <div class="flute-facts__row">
                        <dt class="flute-facts__label">{{ __('admin-payment.invoice.payer') }}</dt>
                        <dd class="flute-facts__value">
                            @if($payer && $payer->id !== $user?->id)
                                <a class="pay-link" href="{{ $playerUrl($payer) }}">{{ $payer->name }}</a>
                            @elseif(!$payer && $invoice->recipientSource)
                                {{ __('admin-payment.invoice.payer_guest') }}
                            @else
                                {{ __('admin-payment.invoice.payer_self') }}
                            @endif
                        </dd>
                    </div>
                    @if($invoice->recipientSource)
                        <div class="flute-facts__row"><dt class="flute-facts__label">{{ __('admin-payment.invoice.recipient') }}</dt><dd class="flute-facts__value">{{ $invoice->recipientSource }}</dd></div>
                    @endif
                </dl>
            </div>
        </section>
    </aside>
</div>
{{-- Delegated: recomputes the before → after of the refund modal (surface bodies run no scripts). --}}
<script src="@at('Core/Modules/Admin/Packages/Payment/Resources/assets/js/reversal-preview.js', true)" defer @nonce></script>
