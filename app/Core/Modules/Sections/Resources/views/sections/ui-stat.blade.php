<div class="fs-stat__box">
    @if (!empty($settings['icon']))
        <x-icon path="{{ $settings['icon'] }}" class="fs-stat__icon" aria-hidden="true" />
    @endif
    <span class="fs-stat__value">{{ $settings['value'] ?? '' }}</span>
    @if (!empty($settings['label']))
        <span class="fs-stat__label">{{ $settings['label'] }}</span>
    @endif
</div>
