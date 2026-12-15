@props(['at' => null, 'mode' => 'relative', 'now' => null])
@php
    $mode = in_array($mode, ['remaining', 'elapsed'], true) ? $mode : 'relative';
    $parse = static fn($value) => match (true) {
        $value instanceof \DateTimeInterface => \Carbon\Carbon::instance($value),
        is_numeric($value) => \Carbon\Carbon::createFromTimestamp((int) $value),
        is_string($value) && $value !== '' => \Carbon\Carbon::parse($value),
        default => null,
    };
    $moment = $parse($at)?->setTimezone(date_default_timezone_get());
    $current = $parse($now) ?? \Carbon\Carbon::now();
    $left = $moment ? $moment->getTimestamp() - $current->getTimestamp() : 0;
    $text = match (true) {
        !$moment => '',
        $mode === 'relative' => \Flute\Core\UI\RelativeTime::text($moment, $current),
        $mode === 'elapsed' => \Flute\Core\UI\Duration::short(max(60, -$left)),
        $left > 0 => __('def.duration.left', ['time' => \Flute\Core\UI\Duration::short($left)]),
        default => __('def.duration.expired'),
    };
@endphp
@if ($moment)
    <time {{ $attributes->merge(['class' => 'relative-time']) }} datetime="{{ $moment->toIso8601String() }}" @unless ($attributes->has('data-tooltip')) title="{{ $moment->isoFormat('LLL') }}" @endunless data-relative-time="{{ $mode }}"
        @if ($mode === 'remaining') data-left="{{ __('def.duration.left') }}" data-expired="{{ __('def.duration.expired') }}" @endif>{{ $text }}</time>
@endif
