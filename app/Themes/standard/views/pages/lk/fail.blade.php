@extends('flute::layouts.app')

@section('robots', 'noindex, follow')

@php
    $invoice = $invoice ?? null;
    $gatewayName = $gatewayName ?? null;
@endphp

@section('title')
    {{ !empty(page()->title) ? transValue(page()->title) : __('lk.error.title') }}
@endsection

@push('content')
    <div class="container">
        <article class="lk-receipt lk-receipt--fail">
            <header class="lk-receipt__head">
                <span class="lk-receipt__mark" aria-hidden="true">
                    <x-icon path="sl.bold.close-circle" />
                </span>
                <h1 class="lk-receipt__title">{{ $title ?? __('lk.status.fail_title') }}</h1>
                @if ($invoice)
                    @include('flute::partials.payments.status-amount', [
                        'value' => $invoice->originalAmount,
                        'currency' => $invoice->currency?->code ?? config('lk.currency_view', 'FC'),
                    ])
                @endif
                <p class="lk-receipt__desc">{{ $desc ?? __('lk.status.fail_desc') }}</p>
            </header>

            <div class="lk-receipt__stub">
                @include('flute::partials.payments.status-details')

                @if ($invoice && !isset($desc))
                    <p class="lk-receipt__note">
                        <x-icon path="sl.linear.info-circle" />{{ __('lk.status.fail_note') }}
                    </p>
                @endif

                <div class="lk-receipt__actions">
                    <x-button type="secondary" size="large" href="{{ url('/') }}" hx-boost="true"
                        hx-target="#main" hx-swap="outerHTML transition:true">
                        {{ __('lk.status.to_home') }}
                    </x-button>
                    @include('flute::partials.payments.status-retry', [
                        'label' => $retry ?? __('lk.error.try_again'),
                        'retryType' => 'primary',
                    ])
                </div>
            </div>
        </article>
    </div>

    @if (config('lk.pay_in_new_window'))
        <script @nonce>
            window.opener?.postMessage({
                paymentStatus: 'error'
            }, '{{ config('app.url') }}');

            window.close();
        </script>
    @endif
@endpush
