@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
    // Dims the wrapped field and shows a hint while the control named `field` matches `value`.
    // Toggled client-side via [data-flute-lock] (applyLocks), the sibling of the show/hide when-group.
    $field = (string) $component->getProp('field', '');
    $value = $component->getProp('value');
    $hint  = (string) $component->getProp('hint', '');
    // Optional fix-it link: resolve the prerequisite instead of a dead end.
    $actionHref  = (string) $component->getProp('actionHref', '');
    $actionLabel = (string) $component->getProp('actionLabel', '');
@endphp
<div
    class="flute-lock"
    data-flute-lock="{{ $field }}"
    @if($value !== null) data-flute-lock-value="{{ $value }}" @endif
>
    <div class="flute-lock__field">
        @foreach($component->getChildren() as $child)
            {!! $render($child) !!}
        @endforeach
    </div>
    @if($hint !== '')
        <p class="flute-lock__hint" hidden>
            <x-icon path="sl.linear.info-circle" class="flute-lock__hint-icon" />
            <span>{!! __($hint) !!}</span>
            @if($actionHref !== '')
                <a class="flute-lock__action" href="{{ $actionHref }}">{{ __($actionLabel) }}</a>
            @endif
        </p>
    @endif
</div>
