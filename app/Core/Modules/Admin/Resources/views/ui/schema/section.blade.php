@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
    $id    = $component->getId();
    $title = $component->getProp('title');
@endphp
<section class="flute-ui-section" @if($id) data-flute-component="{{ $id }}" @endif>
    @if($title)
        <h2 class="flute-ui-section__title">{{ __($title) }}</h2>
    @endif
    @foreach($component->getChildren() as $child)
        {!! $render($child) !!}
    @endforeach
</section>
