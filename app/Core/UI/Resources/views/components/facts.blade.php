@props(['items' => [], 'columns' => 1])
@php($classes = 'facts' . ((int) $columns === 2 ? ' facts--columns-2' : ''))
<dl {{ $attributes->merge(['class' => $classes]) }}>
    @foreach ((array) $items as $label => $value)
        <div class="facts__item"><dt class="facts__label">{{ $label }}</dt><dd class="facts__value">{{ $value }}</dd></div>
    @endforeach
    {{ $slot }}
</dl>
