@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
    $id        = $component->getId();
    $direction = $component->getProp('direction', 'vertical') === 'horizontal' ? 'horizontal' : 'vertical';
    $gap       = $component->getProp('gap', 'md');
    $align     = $component->getProp('align');
@endphp
<div
    class="flute-ui-stack flute-ui-stack--{{ $direction }} flute-ui-stack--gap-{{ $gap }}"
    @if($align) style="--flute-stack-align: {{ $align }};" @endif
    @if($id) data-flute-component="{{ $id }}" @endif
>
    @foreach($component->getChildren() as $child)
        {!! $render($child) !!}
    @endforeach
</div>
