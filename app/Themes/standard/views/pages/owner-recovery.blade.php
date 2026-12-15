@extends('flute::layouts.app')

@section('robots', 'noindex, nofollow')

@section('title')
    {{ __('owner-recovery.title') }}
@endsection

@push('content')
    <div class="container">
        <section class="auth-container owner-recovery-page" data-float-free>
            <div class="auth-panel">
                <div class="auth-pane">
                    <header class="auth-pane__header">
                        <h2>@t('owner-recovery.title')</h2>
                        <p>@t('owner-recovery.subtitle')</p>
                    </header>

                    <div class="auth-pane__body">
                        @include('flute::components.owner-recovery.card', $card)
                    </div>
                </div>
            </div>
        </section>
    </div>
@endpush
