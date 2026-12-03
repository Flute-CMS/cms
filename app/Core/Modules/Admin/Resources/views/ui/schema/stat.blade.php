@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $label = (string) $component->getProp('label', '');
    $value = (string) $component->getProp('value', '');
    $hint  = $component->getProp('hint');
    $trend = $component->getProp('trend');
    $trendDir = (string) $component->getProp('trendDirection', 'up'); // up|down|flat
@endphp
<div class="flute-stat" @if($component->getId()) data-flute-component="{{ $component->getId() }}" @endif>
    <div class="flute-stat__body">
        <span class="flute-stat__label">{{ __($label) }}</span>
        <span class="flute-stat__value" data-odometer="stat:{{ $label }}">{{ $value }}</span>
        <div class="flute-stat__meta">
            @if($trend !== null)
                <span class="flute-stat__trend flute-stat__trend--{{ $trendDir }}">{{ $trend }}</span>
            @endif
            @if($hint)<span class="flute-stat__hint">{{ __($hint) }}</span>@endif
        </div>
    </div>
</div>
