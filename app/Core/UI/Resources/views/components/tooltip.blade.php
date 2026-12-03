@props(['content' => null, 'placement' => 'top', 'delay' => null, 'closeDelay' => null, 'offset' => null, 'showArrow' => false, 'isDisabled' => false, 'trigger' => null])
@php
    $rich = is_object($content);
    $richId = $rich ? uniqid('tooltip-') : null;
    $tip = [];
    if (! filter_var($isDisabled, FILTER_VALIDATE_BOOLEAN)) $tip['data-tooltip'] = $rich ? '#' . $richId : $content;
    if ($rich) $tip['data-tooltip-rich'] = 'true';
    $tip['data-tooltip-placement'] = $placement;
    if ($delay !== null) $tip['data-tooltip-delay'] = $delay;
    if ($closeDelay !== null) $tip['data-tooltip-close-delay'] = $closeDelay;
    if ($offset !== null) $tip['data-tooltip-offset'] = $offset;
    if (filter_var($showArrow, FILTER_VALIDATE_BOOLEAN)) $tip['data-tooltip-arrow'] = 'true';
    if ($trigger === 'focus') $tip['data-tooltip-trigger'] = 'focus';
@endphp
<span {{ $attributes->merge(array_merge(['class' => 'tooltip__trigger', 'tabindex' => '0'], $tip)) }}>{{ $slot }}</span>
@if($rich)<template id="{{ $richId }}">{{ $content }}</template>@endif
