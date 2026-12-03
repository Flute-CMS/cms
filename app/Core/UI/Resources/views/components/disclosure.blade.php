@props(['label', 'open' => false, 'disabled' => false])
@php($expanded = filter_var($open, FILTER_VALIDATE_BOOLEAN))
<details {{ $attributes->merge(['class' => 'disclosure']) }} data-ui-disclosure data-expanded="{{ $expanded ? 'true' : 'false' }}" @if($expanded) open @endif>
    <summary class="disclosure__trigger" @if(filter_var($disabled, FILTER_VALIDATE_BOOLEAN)) aria-disabled="true" data-disabled="true" tabindex="-1" @endif><span>{{ $label }}</span><span class="disclosure__indicator" data-expanded="{{ $expanded ? 'true' : 'false' }}" aria-hidden="true"><x-icon path="sl.linear.alt-arrow-down" /></span></summary>
    <div class="disclosure__body" data-expanded="{{ $expanded ? 'true' : 'false' }}"><div class="disclosure__content" data-expanded="{{ $expanded ? 'true' : 'false' }}"><div class="disclosure__body-inner">{{ $slot }}</div></div></div>
</details>
