@php
    /** @var string $surface */
    /** @var int $id */
    /** @var string $label */
    /** @var string $icon */
@endphp
<button type="button" class="flute-ui-button flute-ui-button--secondary"
    data-flute-surface-open="{{ $surface }}" data-row-id="{{ $id }}" data-surface-params='{"type":"modal","width":"md"}'>
    <x-icon :path="$icon" />
    <span class="flute-ui-button__label">{{ __($label) }}</span>
</button>
