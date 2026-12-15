@php($count = is_numeric($value ?? null) ? (int) $value : 0)
@if($count > 0)
    <span class="flute-badge flute-badge--neutral">
        @if(!empty($icon))<x-icon :path="$icon" />@endif
        @if(!empty($plural))
            {{ trans_choice($plural, $count) }}
        @else
            {{ $count }}@if(!empty($label)) {{ __($label) }}@endif
        @endif
    </span>
@else
    <span class="text-muted">{{ isset($zeroLabel) ? __($zeroLabel) : '—' }}</span>
@endif
