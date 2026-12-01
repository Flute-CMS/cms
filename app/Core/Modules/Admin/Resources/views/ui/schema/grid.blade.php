@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
    $id      = $component->getId();
    $columns = (int) $component->getProp('columns', 12);
    $gap     = $component->getProp('gap', 'md');
@endphp
<div
    class="flute-ui-grid flute-ui-grid--gap-{{ $gap }}"
    style="--flute-grid-columns: {{ max(1, $columns) }};"
    @if($id) data-flute-component="{{ $id }}" @endif
>
    @foreach($component->getChildren() as $child)
        {!! $render($child) !!}
    @endforeach
</div>
