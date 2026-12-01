@props(['heading' => '', 'open' => false])
<details {{ $attributes->merge(['class' => 'accordion__item']) }} @if(filter_var($open, FILTER_VALIDATE_BOOLEAN)) open @endif>
    <summary class="accordion__trigger"><span class="accordion__heading">{{ $heading }}</span><span class="accordion__indicator" aria-hidden="true"><x-icon path="sl.linear.alt-arrow-down" /></span></summary>
    <div class="accordion__panel"><div class="accordion__body"><div class="accordion__body-inner">{{ $slot }}</div></div></div>
</details>
