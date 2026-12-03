@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $name  = (string) $component->getProp('name', $component->getId());
    $value = $component->getProp('value', $component->getProp('default'));
@endphp
<input type="hidden" name="{{ $name }}" value="{{ $value }}" data-field="{{ $name }}">
