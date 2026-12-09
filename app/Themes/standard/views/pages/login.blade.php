@extends('flute::layouts.app')

@section('robots', 'noindex, follow')

@section('title')
    {{ !empty(page()->title) ? transValue(page()->title) : t('auth.header.login') }}
@endsection

@php
    $allowStandardAuth =
        !config('auth.only_social', false) || (config('auth.only_social', false) && sizeof(social()->getAll()) === 0);
    $authLayout = request()->isOnlyHtmx() && config('auth.only_modal') ? 'modal' : 'page';
@endphp

@push('content')
    <div class="container">
        <section class="auth-container auth-container--combined" data-float-free>
            @fragment('auth-card')
                @include('flute::partials.auth-combined', [
                    'social' => $social,
                    'allowStandardAuth' => $allowStandardAuth,
                    'active' => 'login',
                    'layout' => $authLayout,
                ])
            @endfragment
        </section>
    </div>
@endpush
