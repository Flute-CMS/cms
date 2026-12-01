@php
    /** @var string $title @var bool $done @var string|null $meta */
    $done ??= false;
    $meta ??= null;
@endphp
{{-- Ember mesh as the admin banner; the static gradient underneath is the reduced-motion version. --}}
<header class="flute-key__hero {{ $done ? 'is-done' : '' }}" data-flute-key-hero>
    <div class="flute-key__hero-shader" data-flute-keybar-shader aria-hidden="true"></div>
    <div class="flute-key__hero-scrim" aria-hidden="true"></div>
    <div class="flute-key__hero-top">
        @include('admin-main-settings::flute-key.mark')
        @if($done)
            <span class="flute-key__tick" aria-hidden="true"></span>
        @endif
    </div>
    <p class="flute-key__title" aria-hidden="true">{{ $title }}</p>
    @if($meta !== null)
        <p class="flute-key__meta">{{ $meta }}</p>
    @endif
    @unless($done)
    <ul class="flute-key__perks">
        @foreach(['updates' => 'sl.linear.refresh', 'marketplace' => 'sl.linear.widget', 'ai' => 'flute.ai'] as $feature => $icon)
            <li>
                <x-icon :path="$icon" />
                <span>{{ __('admin-main-settings.flute_key.unlock.' . $feature) }}</span>
            </li>
        @endforeach
    </ul>
    @endunless
</header>
