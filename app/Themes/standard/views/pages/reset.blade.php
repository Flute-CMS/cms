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
                        <h2>@t('auth.header.reset')</h2>
                        <p>@t('auth.reset.reset_subtitle')</p>
                    </header>

                    <div class="auth-pane__body">
                        @fragment('reset-card')
                            @include('flute::components.reset.reset-native', ['success' => false, 'loginOrEmail' => ''])
                        @endfragment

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
