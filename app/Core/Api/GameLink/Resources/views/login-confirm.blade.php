@extends('flute::layouts.app')

@section('title', __('gamelink.login.title'))
@section('robots', 'noindex, nofollow')

@push('styles')
    <style>
        .gamelink-login {
            max-width: 26rem;
            margin: 3rem auto;
            padding-inline: 1rem;
        }

        .gamelink-login__who {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 1rem;
        }

        .gamelink-login__text {
            margin-bottom: 1rem;
        }
    </style>
@endpush

@push('content')
    <div class="gamelink-login">
        <x-card :title="__('gamelink.login.title')">
            <div class="gamelink-login__who">
                <x-avatar :src="url($user->getAvatarUrl())" :alt="$user->name" />
                <strong>{{ $user->name }}</strong>
            </div>
            <p class="gamelink-login__text">{{ __('gamelink.login.text', ['%name%' => $user->name]) }}</p>
            <form method="POST" action="{{ url('/link/login/' . $token) }}">
                <input type="hidden" name="_csrf_token" value="{{ csrf_token() }}">
                <x-button type="primary" block submit>{{ __('gamelink.login.submit') }}</x-button>
            </form>
        </x-card>
    </div>
@endpush
