@php /** @var list<array{name: string, constraint: string, href: ?string}> $items */ @endphp
<p class="mp-chips">
    @foreach($items as $item)
        @if($item['href'] !== null)
            <a class="mp-chip mp-chip--link" href="{{ $item['href'] }}">{{ $item['name'] }} <span class="mp-chip__aside">{{ $item['constraint'] }}</span></a>
        @else
            <span class="mp-chip">{{ $item['name'] }} <span class="mp-chip__aside">{{ $item['constraint'] }}</span></span>
        @endif
    @endforeach
</p>
