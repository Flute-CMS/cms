@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
    $id       = $component->getId();
    $label    = $component->getProp('label', '');
    $variant  = $component->getProp('variant', 'primary');
    $size     = $component->getProp('size');
    $type     = in_array($component->getProp('type'), ['submit', 'reset', 'button'], true)
        ? $component->getProp('type') : 'button';
    $action   = $component->getProp('action');
    $icon     = $component->getProp('icon');
    $disabled = (bool) $component->getProp('disabled', false);
    // Plain navigation buttons: no ActionRegistry round-trip.
    $href     = $component->getProp('href');
    // url() hands back an object: as a string it still is the link.
    $href     = $href instanceof \Stringable ? (string) $href : $href;
    $target   = $component->getProp('target');
    // A download link must stay a real navigation: the shell boosts every plain
    // /admin link into a fragment swap unless the anchor carries `download`.
    $download = (bool) $component->getProp('download', false);
    // Row id and params for the action, same contract as table row actions.
    $rowId    = $component->getProp('rowId');
    $params   = (array) $component->getProp('params', []);
    $confirm  = $component->getProp('confirm');
    $surface  = $component->getProp('surface');
    // A submit's own name/value posts after the form's fields, so it overrides a field of the same name.
    $name     = $component->getProp('name');
    $value    = $component->getProp('value');
    $classes  = 'flute-ui-button flute-ui-button--' . $variant . ( $size ? ' flute-ui-button--' . $size : '' );
@endphp
@if(is_string($href) && $href !== '' && !$disabled)
<a
    href="{{ $href }}"
    class="{{ $classes }}"
    @if($target) target="{{ $target }}" rel="noopener noreferrer" @endif
    @if($download) download @endif
    @if($id) data-flute-component="{{ $id }}" @endif
>
    @if($icon)
        <x-icon :path="$icon" />
    @endif
    @if($label !== '')
        <span class="flute-ui-button__label">{{ __($label) }}</span>
    @endif
</a>
@else
<button
    type="{{ $type }}"
    class="{{ $classes }}"
    @if($id) data-flute-component="{{ $id }}" @endif
    @if($name) name="{{ $name }}" value="{{ $value }}" @endif
    @if($action) data-flute-action="{{ $action }}" @endif
    @if($rowId !== null) data-row-id="{{ $rowId }}" @endif
    @if($params !== []) data-action-params='@json($params)' @endif
    @if($confirm) data-confirm="{{ __($confirm) }}" @endif
    @if($confirm && $component->getProp('confirmTone')) data-confirm-tone="{{ $component->getProp('confirmTone') }}" @endif
    @if($surface) data-flute-surface-open="{{ $surface }}" data-surface-params='@json((array) $component->getProp('surfaceParams', []) + ['type' => 'modal'])' @endif
    @if($disabled) disabled @endif
>
    @if($icon)
        <x-icon :path="$icon" />
    @endif
    @if($label !== '')
        <span class="flute-ui-button__label">{{ __($label) }}</span>
    @endif
</button>
@endif
