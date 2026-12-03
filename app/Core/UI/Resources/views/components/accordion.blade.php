@props(['items' => null, 'multiple' => false])
<div {{ $attributes->merge(['class' => 'accordion' . ($multiple ? ' accordion--multiple' : '')]) }}>
    @if($items !== null)
        @foreach($items as $item)
            @include('ui::components.accordion.item', ['heading' => $item['heading'] ?? '', 'open' => $item['open'] ?? false, 'slot' => $item['content'] ?? ''])
        @endforeach
    @else
        {{ $items ?? $slot }}
    @endif
</div>
