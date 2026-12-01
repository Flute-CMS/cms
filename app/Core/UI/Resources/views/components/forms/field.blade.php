@props(['class' => '', 'id' => null, 'label' => null])
<fieldset {{ $attributes->merge(['class' => 'fieldset ' . $class]) }}>
    @if($label)<legend class="fieldset__legend">{{ $label }}</legend>@endif
    <div class="fieldset__field fieldset__field_group">{{ $slot }}</div>
</fieldset>
