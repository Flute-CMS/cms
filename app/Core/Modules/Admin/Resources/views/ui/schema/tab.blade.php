@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
@endphp
@foreach($component->getChildren() as $child)
    {!! $render($child) !!}
@endforeach
