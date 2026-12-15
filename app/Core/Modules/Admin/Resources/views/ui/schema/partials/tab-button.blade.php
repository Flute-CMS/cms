@php
    /** @var \Flute\Admin\UI\Schema\Component $tab */
    /** @var int $i */
    /** @var string $uid */
@endphp
<button
    type="button"
    class="flute-tabs__tab @if($i === 0) is-active @endif"
    data-flute-tab="{{ $tab->getProp('key') ?? $i }}"
    id="{{ $uid }}-tab-{{ $i }}"
    role="tab"
    aria-selected="{{ $i === 0 ? 'true' : 'false' }}"
    aria-controls="{{ $uid }}-panel-{{ $i }}"
    tabindex="{{ $i === 0 ? '0' : '-1' }}"
>
    @if($tab->getProp('icon'))<x-icon :path="$tab->getProp('icon')" />@endif
    <span class="flute-tabs__tab-label">{{ __($tab->getProp('label', 'Tab ' . ($i + 1))) }}</span>
    @if($tab->getProp('badge') !== null)
        <span class="flute-tabs__tab-count">{{ $tab->getProp('badge') }}</span>
    @endif
</button>
