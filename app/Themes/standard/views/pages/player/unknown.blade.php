@extends('flute::layouts.app')

@section('title')
    {{ __('profile.player.unknown_title') }}
@endsection

@section('robots', 'noindex, follow')

@push('content')
    <div class="container">
        <x-empty-state class="profile__empty">
            <p class="profile__empty-title">@t('profile.player.unknown_title')</p>
            <p class="profile__empty-text">{{ __('profile.player.unknown_text', [':type' => $type, ':id' => $value]) }}</p>
        </x-empty-state>
        @foreach ($blocks ?? [] as $block)
            {!! $block !!}
        @endforeach
    </div>
@endpush
