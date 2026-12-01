@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $label = $component->getProp('label');
    $value = (string) $component->getProp('value', '');
    $hint  = $component->getProp('hint');
    $mono  = (bool) $component->getProp('mono', true);
@endphp
<div class="flute-copy-row" @if($component->getId()) data-flute-component="{{ $component->getId() }}" @endif>
    @if($label)
        <span class="flute-copy-row__label">{{ __((string) $label) }}</span>
    @endif
    <div class="flute-copy-row__control">
        <input
            class="flute-copy-row__value @if($mono) flute-copy-row__value--mono @endif"
            type="text"
            value="{{ $value }}"
            readonly
            data-select-on-focus
            @if($label) aria-label="{{ __((string) $label) }}" @endif
        >
        <button
            type="button"
            class="flute-copy-row__btn"
            data-flute-copy="{{ $value }}"
            data-tooltip="{{ __('def.copy') }}"
            aria-label="{{ __('def.copy') }}"
        >
            <x-icon path="sl.linear.copy" />
        </button>
    </div>
    @if($hint)
        <span class="flute-copy-row__hint">{{ __((string) $hint) }}</span>
    @endif
</div>
