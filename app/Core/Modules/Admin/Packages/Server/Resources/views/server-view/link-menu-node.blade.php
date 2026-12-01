@php
    /** @var array<string, mixed> $node */
    $type = (string) $node['type'];
@endphp
<li class="flute-link-menu__item flute-link-menu__item--{{ $type }} @if (!empty($node['disabled'])) is-disabled @endif">
    <span class="flute-link-menu__label" title="{{ $node['id'] }}">
        @if ($type === 'toggle')
            <span class="flute-link-menu__toggle">{{ !empty($node['value']) ? '●' : '○' }}</span>
        @endif
        {{ $node['label'] }}
        @if (!empty($node['price_label']))
            <span class="flute-link-menu__price">{{ $node['price_label'] }}</span>
        @endif
    </span>
    @if ($type === 'button')
        <span class="flute-link-menu__meta">{{ $node['action']['type'] ?? '' }}</span>
    @endif
    @if (!empty($node['reason']))
        <span class="flute-link-menu__meta">{{ $node['reason'] }}</span>
    @endif
    @if (!empty($node['image']))
        <img class="flute-link-menu__image" src="{{ $node['image'] }}" alt="" loading="lazy">
    @endif
    @if (!empty($node['description']))
        <p class="flute-link-menu__desc">{{ strip_tags($node['description']) }}</p>
    @endif
    @if ($type === 'page' && !empty($node['items']))
        <ul class="flute-link-menu__children">
            @foreach ($node['items'] as $child)
                @include('admin-server::server-view.link-menu-node', ['node' => $child])
            @endforeach
        </ul>
    @endif
</li>
