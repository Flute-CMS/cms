@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    // Read before the tag: inside <x-…> attributes `$component` is Blade's own component.
    $menuItems = (array) $component->getProp('items', []);
    $menuAsk = $component->getProp('ask');
@endphp
<x-admin::more-menu :items="$menuItems" :ask="$menuAsk" />
