@props(['actor' => null, 'at' => null])
<li {{ $attributes->merge(['class' => 'timeline__item']) }}>
    <p class="timeline__text">@if ($actor !== null && (string) $actor !== '')<span class="timeline__actor">{{ $actor }}</span> @endif{{ $slot }}</p>
    @if ($at !== null && $at !== '')<x-relative-time :at="$at" class="timeline__time" />@endif
    @isset($note)<div class="timeline__note">{{ $note }}</div>@endisset
</li>
