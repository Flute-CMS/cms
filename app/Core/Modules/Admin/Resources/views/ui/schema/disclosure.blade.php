@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
    // Fields inside stay part of the enclosing form: <details> only hides them.
    $id    = $component->getId();
    $label = (string) $component->getProp('label', 'def.more_options');
    $hint  = (string) $component->getProp('hint', '');
@endphp
<details class="flute-disclosure" @if($id) data-flute-component="{{ $id }}" @endif @if($component->getProp('open')) open @endif>
    <summary class="flute-disclosure__summary">
        <x-icon path="sl.linear.alt-arrow-right" class="flute-disclosure__chevron" />
        <span>{{ __($label) }}</span>
        @if($hint !== '')
            <span class="flute-disclosure__hint">{{ __($hint) }}</span>
        @endif
    </summary>
    <div class="flute-disclosure__body">
        @foreach($component->getChildren() as $child)
            {!! $render($child) !!}
        @endforeach
    </div>
</details>
