@extends('flute::layouts.app')

@section('robots', 'noindex, follow')

@section('title')
    {{ !empty(page()->title) ? transValue(page()->title) : t('auth.header.register') }}
@endsection

@php
    $authLayout = request()->isOnlyHtmx() && config('auth.only_modal') ? 'modal' : 'page';
@endphp

@push('content')
    <div class="container">
        <section class="auth-container auth-container--combined" data-float-free>
            @fragment('register-card')
                @include('flute::partials.auth-combined', [
                    'social' => $social,
                    'active' => 'register',
                    'layout' => $authLayout,
                ])
            @endfragment
        </section>
    </div>
@endpush
