@props([
    'type' => 'spark',
    'state' => 'default',
    'size' => 64,
    'color' => null,
    'label' => null,
])

@php
    $px = max(16, (int) $size);
    $state = $state === 'thinking' ? 'working' : $state;
    $state = in_array($state, ['working', 'sleeping', 'happy', 'alert', 'error'], true) ? $state : 'default';
    $says = trim((string) $slot) !== '';
    $hostAttributes = $says ? $attributes->only([])->class('bot-avatar') : $attributes->merge(['class' => 'bot-avatar']);
@endphp

@if ($says)
<span {{ $attributes->merge(['class' => 'bot-say']) }}>
@endif
<span
    {{ $hostAttributes }}
    data-bot-avatar="{{ $type }}"
    data-state="{{ $state }}"
    data-size="{{ $px }}"
    @if ($color) data-color="{{ $color }}" @endif
    @if ($label) data-label="{{ $label }}" role="img" aria-label="{{ $label }}" @else aria-hidden="true" @endif
    style="position: relative; display: inline-block; flex: none; width: {{ $px }}px; height: {{ $px }}px; vertical-align: middle;"
>
    <span data-bot-avatar-fallback style="display: block; width: 100%; height: 100%;"><x-icon path="flute.ai" style="width: 100%; height: 100%;" /></span>
</span>
@if ($says)
    <span class="bot-say__bubble">{{ $slot }}</span>
</span>
@endif
@include('ui::partials.fx-scripts', ['bundle' => true, 'part' => 'avatar'])
