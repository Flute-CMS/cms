@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
    $id      = $component->getId();
    $columns = (int) $component->getProp('columns', 12);
    $gap     = $component->getProp('gap', 'md');
    // fillLast: a lone card in the last row of two columns takes the whole row instead of leaving half of it empty.
    $fillLast = (bool) $component->getProp('fillLast', false);
@endphp
<div
    class="flute-ui-grid flute-ui-grid--gap-{{ $gap }} @if($fillLast) flute-ui-grid--fill-last @endif"
    style="--flute-grid-columns: {{ max(1, $columns) }};"
    @if($id) data-flute-component="{{ $id }}" @endif
>
    @foreach($component->getChildren() as $child)
        {!! $render($child) !!}
    @endforeach
</div>
