@props(['user' => null, 'badges' => null, 'link' => false, 'color' => true])
@php
    $shown = $user instanceof \Flute\Core\Database\Entities\User
        ? app(\Flute\Core\Modules\Profile\NameDecorations::class)->of($user, $badges === null ? null : (int) $badges)
        : null;
@endphp
@if ($shown !== null)
    <span {{ $attributes->merge(['class' => 'name-line']) }}>
        @if ($shown['tag'])
            <span class="name-line__tag">{{ $shown['tag']->label }}</span>
        @endif
        {!! $user->getDisplayName((string) ($shown['style']?->class ?? ''), filter_var($color, FILTER_VALIDATE_BOOLEAN), filter_var($link, FILTER_VALIDATE_BOOLEAN)) !!}
        @foreach ($shown['badges'] as $badge)
            @if ($badge->image)
                <span class="name-line__badge name-line__badge--image" data-tooltip="{{ $badge->label }}"><img src="{{ $badge->image }}" alt="{{ $badge->label }}" loading="lazy" decoding="async" @if ($badge->ratio > 0) style="aspect-ratio: {{ $badge->ratio }}" @endif></span>
            @elseif ($badge->icon !== '')
                <span class="name-line__badge" role="img" aria-label="{{ $badge->label }}" data-tooltip="{{ $badge->label }}" @if ($badge->color) style="--name-badge-color: {{ $badge->color }}" @endif><x-icon :path="$badge->icon" aria-hidden="true" /></span>
            @else
                <span class="name-line__tag">{{ $badge->label }}</span>
            @endif
        @endforeach
    </span>
@endif
