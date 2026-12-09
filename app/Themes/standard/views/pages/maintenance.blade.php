@extends('flute::layouts.error')

@php
    $bare = true;
@endphp

@section('title')
    {{ $title ?? __('def.maintenance_mode') }}
@endsection

@push('content')
    <div class="err-page err-page--bare" data-code="503">
        <div class="err-page__content">
            <div class="err-page__brand"><x-header.logo :show-text="true" /></div>

            <h1 class="err-page__title">{{ $title ?? __('def.maintenance_mode') }}</h1>

            <p class="err-page__description">{{ __('def.maintenance_description') }}</p>

            @if (!empty($message))
                <div class="err-page__notice">
                    <strong>{{ __('def.maintenance_admin_message') }}</strong>
                    <p>{{ $message }}</p>
                </div>
            @endif

            @if (!empty($showTimer) && !empty($endTime))
                <div class="err-page__timer">
                    <span>{{ __('def.maintenance_timer_heading') }}</span>
                    <div class="mt-timer" id="mt-timer" data-end="{{ $endTime }}">
                        <div class="mt-timer__segment" id="mt-days-segment" hidden>
                            <span class="mt-timer__value" id="mt-days">--</span>
                            <span class="mt-timer__label">{{ __('def.timer_days') }}</span>
                        </div>
                        <div class="mt-timer__segment">
                            <span class="mt-timer__value" id="mt-hours">--</span>
                            <span class="mt-timer__label">{{ __('def.timer_hours') }}</span>
                        </div>
                        <div class="mt-timer__segment">
                            <span class="mt-timer__value" id="mt-minutes">--</span>
                            <span class="mt-timer__label">{{ __('def.timer_minutes') }}</span>
                        </div>
                        <div class="mt-timer__segment">
                            <span class="mt-timer__value" id="mt-seconds">--</span>
                            <span class="mt-timer__label">{{ __('def.timer_seconds') }}</span>
                        </div>
                    </div>
                </div>
            @endif

            <div class="err-page__actions">
                <button type="button" class="err-page__btn err-page__btn--primary" data-reload-page>
                    {{ __('def.maintenance_try_again') }}
                </button>

                @if (!user()->isLoggedIn() && config('app.auth_enabled', true))
                    @if (config('auth.only_modal'))
                        <button type="button" class="err-page__btn" data-modal-open="auth-modal">
                            {{ __('def.maintenance_staff_login') }}
                        </button>
                    @else
                        <a class="err-page__btn" href="{{ url('login') }}">{{ __('def.maintenance_staff_login') }}</a>
                    @endif
                @endif
            </div>
        </div>
    </div>

    @if (!empty($showTimer) && !empty($endTime))
        <script @nonce>
            (function() {
                var timer = document.getElementById('mt-timer');
                if (!timer || timer.dataset.init) return;
                timer.dataset.init = '1';

                var end = new Date(timer.dataset.end).getTime();
                var dSeg = document.getElementById('mt-days-segment');
                var dEl = document.getElementById('mt-days');
                var hEl = document.getElementById('mt-hours');
                var mEl = document.getElementById('mt-minutes');
                var sEl = document.getElementById('mt-seconds');

                function pad(n) { return n < 10 ? '0' + n : '' + n; }

                function tick() {
                    if (!document.body.contains(timer)) return;

                    var diff = Math.max(0, end - Date.now());

                    if (diff <= 0) {
                        hEl.textContent = '00';
                        mEl.textContent = '00';
                        sEl.textContent = '00';
                        setTimeout(function() { location.reload(); }, 3000);
                        return;
                    }

                    var s = Math.floor(diff / 1000);
                    var d = Math.floor(s / 86400);
                    dSeg.hidden = d === 0;
                    dEl.textContent = '' + d;
                    hEl.textContent = pad(Math.floor((s % 86400) / 3600));
                    mEl.textContent = pad(Math.floor((s % 3600) / 60));
                    sEl.textContent = pad(s % 60);

                    setTimeout(tick, 1000);
                }

                tick();
            })();
        </script>
    @endif
@endpush
