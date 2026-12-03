@php
    /** Quiet admin error body for Product Shell (no legacy admin::app chrome). */
    $code = (int) ($code ?? 404);
    $message = (string) ($message ?? __('def.page_not_found'));
    $description = match ($code) {
        404 => __('error.404_description'),
        403 => __('error.403_description'),
        500 => __('error.500_description'),
        default => __('error.default_description'),
    };
    $icon = match ($code) {
        403 => 'sl.linear.lock',
        500 => 'sl.linear.danger-circle',
        default => 'sl.linear.compass',
    };
    $homeUrl = (string) url('/admin');
@endphp
<div class="flute-admin-error" data-flute-admin-error="{{ $code }}">
    <div class="flute-empty-state flute-admin-error__state">
        <span class="flute-empty-state__icon" aria-hidden="true">
            <x-icon :path="$icon" />
        </span>
        <p class="flute-admin-error__code">{{ $code }}</p>
        <p class="flute-empty-state__title">{{ $message }}</p>
        <p class="flute-empty-state__desc">{{ $description }}</p>
        <div class="flute-empty-state__actions flute-admin-error__actions">
            <a class="flute-ui-button flute-ui-button--primary" href="{{ $homeUrl }}">
                <x-icon path="sl.linear.home-2" />
                <span>{{ __('def.back_home') }}</span>
            </a>
            @if ($code === 404)
                @php $prevUrl = (string) url()->previous(); @endphp
                @if ($prevUrl !== '' && $prevUrl !== (string) url()->current())
                    <a class="flute-ui-button flute-ui-button--secondary" href="{{ $prevUrl }}">
                        <x-icon path="sl.linear.arrow-left" />
                        <span>{{ __('error.go_back') }}</span>
                    </a>
                @endif
            @endif
        </div>
    </div>
</div>
