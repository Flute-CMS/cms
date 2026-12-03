@props(['content'])

@php
    $id = 'help-tip-' . uniqid();
@endphp

{{-- Not the kit's <x-popover> (an overlay). Do not register it as `popover`: it shadows the kit alias. --}}
<sup id="{{ $id }}" data-popover-trigger="true" data-popover-content="{{ $content }}" class="popover-trigger"
    aria-haspopup="true" aria-expanded="false" tabindex="0" role="button">
    <x-icon path="sl.linear.question-circle" width="1em" height="1em" />
</sup>
