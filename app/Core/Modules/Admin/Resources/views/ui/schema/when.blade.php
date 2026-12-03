@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
    // Shown while control `field` matches `value` (any truthy value when null). Nested groups stack via `depth`; client: admin-tables-*.js applyReactive().
    $field = (string) $component->getProp('field', '');
    $value = $component->getProp('value'); // string|null (comma-separated)
    $depth = max(0, (int) $component->getProp('depth', 0));
@endphp
<div
    class="flute-when"
    data-flute-when="{{ $field }}"
    data-when-depth="{{ $depth }}"
    @if($value !== null) data-flute-when-value="{{ $value }}" @endif
>
    <div class="flute-when__inner">
        @foreach($component->getChildren() as $child)
            {!! $render($child) !!}
        @endforeach
    </div>
</div>
