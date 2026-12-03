@php
    /** @var array<string, mixed>|null $cta */
    $size = $size ?? null;
    $variant = $variant ?? 'secondary';
    $classes = 'flute-ui-button flute-ui-button--' . $variant . ($size ? ' flute-ui-button--' . $size : '');
@endphp
@if($cta === null)
    <span class="mp-cta-note">{{ __('admin-marketplace.state.incompatible_hint') }}</span>
@elseif(!empty($cta['busy']))
    <button type="button" class="{{ $classes }}" aria-busy="true" data-mp-install="{{ $cta['poll'] }}"
        data-mp-preparing="{{ __('admin-marketplace.state.preparing') }}"
        data-mp-installing="{{ __('admin-marketplace.state.installing') }}">
        <span class="flute-ui-button__label" aria-live="polite">{{ __($cta['label']) }}</span>
    </button>
@elseif(!empty($cta['href']))
    <a class="{{ $classes }}" href="{{ $cta['href'] }}" @if(!empty($cta['external'])) target="_blank" rel="noopener noreferrer" @endif>
        <x-icon :path="$cta['icon']" />
        <span class="flute-ui-button__label">{{ __($cta['label']) }}</span>
    </a>
@else
    <button type="button" class="{{ $classes }}" data-flute-action="{{ $cta['action'] }}" data-row-id="{{ $cta['rowId'] }}" data-confirm="{{ $cta['confirm'] }}" @if(!empty($cta['confirmTone'])) data-confirm-tone="{{ $cta['confirmTone'] }}" @endif>
        <x-icon :path="$cta['icon']" />
        <span class="flute-ui-button__label">{{ __($cta['label']) }}</span>
    </button>
@endif
