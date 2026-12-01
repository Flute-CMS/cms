@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
    $id      = $component->getId();
    $label   = $component->getProp('label', '');
    // href is assumed pre-sanitized server-side (UrlSanitizer); escaped on output.
    $href    = (string) $component->getProp('href', '#');
    $variant = $component->getProp('variant', 'default');
    $icon    = $component->getProp('icon');
    $target  = $component->getProp('target') === '_blank' ? '_blank' : null;
@endphp
<a
    href="{{ $href }}"
    class="flute-ui-link flute-ui-link--{{ $variant }}"
    @if($id) data-flute-component="{{ $id }}" @endif
    @if($target) target="{{ $target }}" rel="noopener noreferrer" @endif
>
    @if($icon)
        <x-icon :path="$icon" />
    @endif
    @if($label !== '')
        <span class="flute-ui-link__label">{{ __($label) }}</span>
    @endif
</a>
