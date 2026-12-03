@props(['class' => '', 'label' => null, 'legend' => null])
@php($attributes = $attributes ?? new \Illuminate\View\ComponentAttributeBag())
<fieldset {{ $attributes->merge(['class' => 'fieldset ' . $class]) }}>
    @if(isset($legend))<legend class="fieldset__legend">{{ $legend }}</legend>@elseif($label instanceof \Illuminate\Contracts\Support\Htmlable)<legend class="fieldset__legend">{!! $label->toHtml() !!}</legend>@elseif($label !== null)<legend class="fieldset__legend">{{ $label }}</legend>@endif
    <div class="fieldset__field fieldset__field_group">{{ $slot }}</div>
    @isset($actions)<div class="fieldset__actions">{{ $actions }}</div>@endisset
</fieldset>
