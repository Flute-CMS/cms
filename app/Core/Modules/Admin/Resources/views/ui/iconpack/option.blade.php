@php
    /**
     * @var array{name: string, count: string, items: list<array{url?: string, color?: ?string}>} $pack
     * @var bool $count false for the chosen value: the count is under the select then
     */
@endphp
<span class="flute-iconpack-option">
    <span class="flute-iconpack-option__name">{{ $pack['name'] }}</span>
    <span class="flute-iconpack-option__icons" aria-hidden="true">
        @foreach(array_slice($pack['items'], 0, 5) as $item)
            @if(($item['url'] ?? '') !== '')
                <img src="{{ $item['url'] }}" width="30" height="18" alt="" loading="lazy" decoding="async">
            @elseif(!empty($item['color']))
                <span class="flute-iconpack-option__dot" style="--tier: {{ $item['color'] }}"></span>
            @endif
        @endforeach
    </span>
    @if($count)
        <span class="flute-iconpack-option__count">{{ $pack['count'] }}</span>
    @endif
</span>
