@extends('flute::layouts.error')

@php
    $code = (int) $code;
    $title = $code >= 500 ? __('def.internal_server_error') : $message;
    $descriptionKey = in_array($code, [401, 403, 404, 419, 429, 500], true)
        ? "error.{$code}_description"
        : 'error.default_description';
    $needsLogin = $code === 401 && !user()->isLoggedIn();
    // `back`: ['url' => …, 'label' => …], the page that leads on, set by the controller that refused.
    $back = $back ?? null;
    $prevUrl = (string) url()->previous();
@endphp

@section('title')
    {{ $needsLogin ? $title : $code.' · '.$title }}
@endsection

@push('content')
    {{-- Numeral, one heading, one line, one primary action. No illustration. --}}
    <div class="err-page" data-code="{{ $code }}">
        <div class="err-page__content">
            @unless ($needsLogin)
                <p class="err-page__code" aria-hidden="true">{{ $code }}</p>
            @endunless

            <h1 class="err-page__title">{{ $title }}</h1>

            <p class="err-page__description">{{ $description ?? __($descriptionKey) }}</p>

            <div class="err-page__actions" hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true">
                @if ($needsLogin)
                    <button type="button" class="err-page__btn err-page__btn--primary" data-modal-open="auth-modal">
                        {{ __('def.login') }}
                    </button>
                @elseif ($code >= 500)
                    <button type="button" class="err-page__btn err-page__btn--primary" data-reload-page>
                        {{ __('error.try_again') }}
                    </button>
                @elseif ($back)
                    <a href="{{ $back['url'] }}" class="err-page__btn err-page__btn--primary">{{ $back['label'] }}</a>
                @endif

                <a href="{{ url('/') }}"
                    class="err-page__btn {{ $needsLogin || $code >= 500 || $back ? '' : 'err-page__btn--primary' }}">
                    {{ __('def.back_home') }}
                </a>

                @if ($code < 500 && !$needsLogin && !$back)
                    <a href="{{ $prevUrl }}" class="err-page__btn"
                        @if (str_contains($prevUrl, 'admin/')) hx-boost="false" @endif>
                        {{ __('error.go_back') }}
                    </a>
                @endif
            </div>

            @if ($code === 404)
                <button type="button" class="err-page__search" data-global-search-open>
                    <x-icon path="sl.linear.magnifer" />
                    <span>{{ __('search_module.ui.placeholder') }}</span>
                    <x-kbd>⌘K</x-kbd>
                </button>

                @if (\Flute\Core\Modules\Studio\Http\StudioInjector::requested() === '' && ($_free = \Flute\Core\Modules\Studio\Http\StudioMissingPage::here()) !== null)
                    <a href="{{ url('/' . $_free) }}?studio=1" class="err-page__btn" hx-boost="false">{{ __('studio-editor.pages.absent.here') }}</a>
                @endif
            @endif
        </div>
    </div>
@endpush
