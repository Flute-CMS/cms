@extends('flute::layouts.app')

@section('robots', 'noindex, follow')

@section('title')
    {{ __('lk_code.title', ['gateway' => $gateway->name]) }}
@endsection

@push('content')
    @php($shop = is_string($shop) && preg_match('~^https?://~i', trim($shop)) === 1 ? trim($shop) : null)
    <div class="container">
        <x-card class="lk-status lk-status--pending">
            <x-typography variant="h1" class="lk-status__title">{{ __('lk_code.title', ['gateway' => $gateway->name]) }}</x-typography>
            <x-typography variant="body" color="muted" class="lk-status__desc">
                {{ $shop !== null ? __('lk_code.desc_shop') : __('lk_code.desc') }}
            </x-typography>

            @if ($shop !== null)
                <iframe src="{{ $shop }}" title="{{ $gateway->name }}" width="100%" height="560"
                    referrerpolicy="no-referrer" allow="payment"></iframe>
            @endif

            <form method="POST" action="{{ url('/lk/code/' . $gateway->adapter) }}">
                @csrf
                <div class="lk-section">
                    <label class="lk-section__title" for="lk-code">{{ __('lk_code.field') }}</label>
                    <div class="lk-field">
                        <input id="lk-code" name="code" class="lk-field__input" type="text" required maxlength="80"
                            autocomplete="one-time-code" autocapitalize="off" spellcheck="false" />
                    </div>
                </div>
                <div class="lk-status__actions">
                    <x-button type="primary" size="large" :block="true" :submit="true">{{ __('lk_code.submit') }}</x-button>
                </div>
            </form>
        </x-card>
    </div>
@endpush
