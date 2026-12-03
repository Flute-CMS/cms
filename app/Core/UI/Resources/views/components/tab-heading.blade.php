@props(['name' => 'tab', 'active' => false, 'disabled' => false, 'url' => null, 'badge' => null, 'icon' => null, 'withoutHtmx' => false, 'reloadable' => false, 'label' => null])
@php
    $name = preg_replace('/[^\w-]/', '_', (string) $name);
    $active = filter_var($active, FILTER_VALIDATE_BOOLEAN);
    $disabled = filter_var($disabled, FILTER_VALIDATE_BOOLEAN);
    $label = $label ?? $slot;
    // Text, escaped or not, prints escaped once; a slot stays markup.
    $label = $label instanceof \Illuminate\Contracts\Support\Htmlable ? $label : htmlspecialchars_decode((string) $label, ENT_QUOTES);
@endphp
<a {{ $attributes->merge(['class' => 'tabs__tab']) }} data-tab-heading="{{ $name }}" role="tab" id="tab-{{ $name }}"
    data-tab-id="tab__{{ $name }}" data-reloadable="{{ filter_var($reloadable, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false' }}"
    aria-selected="{{ $active ? 'true' : 'false' }}" data-selected="{{ $active ? 'true' : 'false' }}" aria-controls="tab__{{ $name }}" tabindex="{{ $active ? '0' : '-1' }}"
    @if($url) href="{{ $url }}" data-tab-url="{{ $url }}" @if($withoutHtmx) data-tab-navigate="true" @endif @endif
    @if($disabled) aria-disabled="true" @endif>
    <span class="tabs__separator" aria-hidden="true"></span>
    @if($icon)<x-icon :path="$icon" aria-hidden="true" />@endif
    {{ $label }}
    @if($badge !== null)<x-badge size="small" aria-hidden="true">{{ $badge }}</x-badge>@endif
</a>
