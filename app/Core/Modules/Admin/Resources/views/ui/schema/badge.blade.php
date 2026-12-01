@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $text  = (string) $component->getProp('text', '');
    $color = (string) $component->getProp('color', 'default'); // default|success|warning|danger|info|muted
    $icon  = $component->getProp('icon');
@endphp
<span class="flute-badge flute-badge--{{ $color }}" @if($component->getId()) data-flute-component="{{ $component->getId() }}" @endif>
    @if($icon)<x-icon :path="$icon" />@endif
    {{ __($text) }}
</span>
