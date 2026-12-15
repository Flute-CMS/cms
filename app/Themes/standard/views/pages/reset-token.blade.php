@extends('flute::layouts.app')

@section('robots', 'noindex, follow')

@section('title')
    {{ !empty(page()->title) ? transValue(page()->title) : t('auth.header.reset') }}
@endsection

@push('content')
    <div class="container">
        <section class="auth-container" data-float-free>
            <div class="auth-panel">
                <div class="auth-pane">
                    <header class="auth-pane__header">
                        <h2>{{ ($valid ?? true) ? __('auth.reset.reset_password') : __('auth.reset.link_invalid') }}</h2>
                        <p>{{ ($valid ?? true) ? __('auth.reset.token_subtitle') : __('auth.reset.link_invalid_text') }}</p>
                    </header>

                    <div class="auth-pane__body">
                        @if ($valid ?? true)
                            @fragment('reset-token-card')
                                @include('flute::components.reset.reset-token-native', ['token' => $token])
                            @endfragment
                        @else
                            <x-button type="accent" class="w-100" href="{{ url('/forgot-password') }}" data-reset-request-new>
                                @t('auth.reset.request_new')
                            </x-button>
                        @endif

                        <p class="auth-footer">
                            @t('auth.reset.remember_password')
                            @if (config('auth.only_modal'))
                                <x-link type="accent" data-modal-open="auth-modal">@t('auth.login')</x-link>
                            @else
                                <x-link type="accent" hx-boost="true" hx-target="#main"
                                    hx-swap="outerHTML transition:true" href="{{ url('/login') }}">@t('auth.login')</x-link>
                            @endif
                        </p>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endpush
