@extends('flute::layouts.app')

@section('robots', 'noindex, follow')

@php
    $invoice = $invoice ?? null;
    $gatewayName = $gatewayName ?? null;
    $isPending = $invoice && !$invoice->isPaid;
    $forName = $invoice?->recipientSource !== null
        ? \Flute\Core\Modules\Payments\Recipients\PaymentRecipients::mask($invoice->user->name)
        : null;
@endphp

@section('title')
    {{ !empty(page()->title) ? transValue(page()->title) : __('lk.success.title') }}
@endsection

@push('content')
    <div class="container">
        <article class="lk-receipt {{ $isPending ? 'lk-receipt--pending' : 'lk-receipt--success' }}">
            <header class="lk-receipt__head">
                <span class="lk-receipt__mark" aria-hidden="true">
                    <x-icon :path="$isPending ? 'sl.bold.clock-circle' : 'sl.bold.check-circle'" />
                </span>
                <h1 class="lk-receipt__title">
                    @if ($isPending)
                        {{ __('lk.status.pending_title') }}
                    @elseif ($forName !== null)
                        {{ __('lk.status.for_recipient', ['name' => $forName]) }}
                    @else
                        {{ __('lk.status.paid_title') }}
                    @endif
                </h1>
                @if ($invoice)
                    @include('flute::partials.payments.status-amount', $isPending
                        ? ['value' => $invoice->originalAmount, 'currency' => $invoice->currency?->code ?? config('lk.currency_view', 'FC')]
                        : ['value' => $invoice->creditedAmount ?? $invoice->amount, 'currency' => config('lk.currency_view', 'FC'), 'sign' => '+'])
                @endif
                <p class="lk-receipt__desc">
                    {{ $isPending ? __('lk.status.pending_desc') : ($forName !== null ? __('lk.status.paid_desc_for') : __('lk.status.paid_desc')) }}
                </p>
            </header>

            <div class="lk-receipt__stub">
                @include('flute::partials.payments.status-details')

                <div class="lk-receipt__actions">
                    @include('flute::partials.payments.status-retry', ['label' => __('lk.success.top_up_again')])
                    @if ($isPending)
                        <x-button type="primary" size="large" href="{{ request()->getRequestUri() }}">
                            <x-icon path="sl.linear.refresh" /> {{ __('lk.status.refresh') }}
                        </x-button>
                    @else
                        <x-button type="primary" size="large" href="{{ url('/') }}" hx-boost="true"
                            hx-target="#main" hx-swap="outerHTML transition:true">
                            {{ __('lk.status.to_home') }}
                        </x-button>
                    @endif
                </div>
            </div>
        </article>
    </div>

    @if (config('lk.pay_in_new_window'))
        <script @nonce>
            window.opener?.postMessage({
                paymentStatus: 'success'
            }, '{{ config('app.url') }}');

            window.close();
        </script>
    @endif
@endpush
