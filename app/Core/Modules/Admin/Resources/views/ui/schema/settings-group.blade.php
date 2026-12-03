@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
    $title    = (string) $component->getProp('title', '');
    $advanced = (bool) $component->getProp('advanced', false);
@endphp
@if($advanced)
    <details class="flute-settings-group flute-settings-group--advanced">
        <summary class="flute-settings-group__summary">
            <x-icon path="sl.linear.alt-arrow-right" class="flute-settings-group__chevron" />
            <span>{{ __($title) }}</span>
        </summary>
        <div class="flute-settings-group__body">
            @foreach($component->getChildren() as $child)
                {!! $render($child) !!}
            @endforeach
        </div>
    </details>
@else
    <section class="flute-settings-group">
        @if($title !== '')
            <h3 class="flute-settings-group__title">{{ __($title) }}</h3>
        @endif
        <div class="flute-settings-group__body">
            @foreach($component->getChildren() as $child)
                {!! $render($child) !!}
            @endforeach
        </div>
    </section>
@endif
