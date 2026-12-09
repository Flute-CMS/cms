@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
    // Shown while control `field` matches `value` (any truthy value when null). Nested groups stack via `depth`; client: admin-tables-*.js applyReactive().
    $field = (string) $component->getProp('field', '');
    $value = $component->getProp('value'); // string|null (comma-separated)
    $depth = max(0, (int) $component->getProp('depth', 0));
    // Off when the controlling field is not the one right above, e.g. in another card.
    $indent = $component->getProp('indent', true) !== false;
@endphp
<div
    class="flute-when @unless($indent) flute-when--flat @endunless"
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
