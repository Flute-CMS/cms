@props(['value' => '', 'description' => null, 'disabled' => false, 'selected' => false, 'variant' => 'default', 'indicator' => 'checkmark', 'selectionMode' => null, 'submenu' => false, 'title' => null, 'icon' => null])
@php
    // A submenu item shows its chevron instead of the selection indicator; with a `title` its slot is the nested menu.
    // Without a `title` the slot is the label (chevron-only, back-compat with the old submenu markup).
    $hasSubmenu = filter_var($submenu, FILTER_VALIDATE_BOOLEAN);
    $isDisabled = filter_var($disabled, FILTER_VALIDATE_BOOLEAN);
    $nested = $hasSubmenu && $title !== null;
    $label = $nested ? $title : $slot;
@endphp
@if($nested)<div class="menu-item__submenu-wrap" data-menu-submenu-wrap>@endif
<button type="button" {{ $attributes->merge(['class' => 'menu-item menu-item--' . ($variant === 'danger' ? 'danger' : 'default')]) }} role="menuitem" data-menu-value="{{ $value }}" tabindex="-1" data-selected="{{ filter_var($selected, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false' }}" @if($hasSubmenu) data-has-submenu="true" aria-haspopup="menu" aria-expanded="false" @endif @if($selectionMode) data-selection-mode="{{ $selectionMode === 'multiple' ? 'multiple' : 'single' }}" @endif @disabled($isDisabled) @if($isDisabled) aria-disabled="true" data-disabled="true" @endif>@if($icon)<x-icon :path="$icon" class="menu-item__icon" aria-hidden="true" />@endif<span class="menu-item__content"><span data-slot="label">{{ $label }}</span>@if($description)<span data-slot="description">{{ $description }}</span>@endif</span>@if($hasSubmenu || $selectionMode || filter_var($selected, FILTER_VALIDATE_BOOLEAN))<span class="menu-item__indicator{{ $hasSubmenu ? ' menu-item__indicator--submenu' : '' }}" data-slot="{{ $hasSubmenu ? 'submenu-indicator' : 'menu-item-indicator' }}" aria-hidden="true">@if($hasSubmenu)<x-icon path="sl.linear.alt-arrow-right" />@elseif($indicator === 'dot')<span class="menu-item__dot" data-slot="menu-item-indicator--dot" aria-hidden="true"></span>@else<x-icon path="sl.linear.unread" data-slot="menu-item-indicator--checkmark" />@endif</span>@endif</button>
@if($nested)<div class="menu__popover popover menu-item__submenu" role="menu" hidden data-menu-submenu data-placement="right"><div class="menu">{{ $slot }}</div></div></div>@endif
