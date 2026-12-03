@if ($invoice)
    @php
        $logo = $gatewayLogo ?? null;
        $paid = number_format($invoice->originalAmount, 2, '.', ' ') . ' ' . ($invoice->currency?->code ?? config('lk.currency_view', 'FC'));
    @endphp
    <dl class="lk-receipt__details">
        @if ($invoice->recipientSource !== null)
            <div>
                <dt>{{ __('lk.recipient.for') }}</dt>
                <dd>{{ \Flute\Core\Modules\Payments\Recipients\PaymentRecipients::mask($invoice->user->name) }}</dd>
            </div>
        @endif
        <div>
            <dt>{{ __('lk.base_amount') }}</dt>
            <dd>{{ $paid }}</dd>
        </div>
        <div>
            <dt>{{ __('lk.status.method') }}</dt>
            <dd class="lk-receipt__method">
                @if ($logo)
                    <img src="{{ $logo }}" alt="" loading="lazy" />
                @endif
                {{ $gatewayName }}
            </dd>
        </div>
        <div>
            <dt>{{ __('lk.status.transaction') }}</dt>
            <dd><x-copy-value :value="$invoice->transactionId" /></dd>
        </div>
        <div>
            <dt>{{ __('lk.status.date') }}</dt>
            <dd>{{ ($invoice->paidAt ?? $invoice->createdAt)->format('d.m.Y, H:i') }}</dd>
        </div>
    </dl>
@endif
