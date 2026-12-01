@php
    $items = array_values(array_filter(
        is_array($settings['items'] ?? null) ? $settings['items'] : [],
        static fn($item) => is_array($item) && trim((string) ($item['image'] ?? '')) !== '',
    ));
@endphp
<div class="fs-logos__inner">
    @include('sections::partials.head', ['settings' => $settings, 'block' => 'logos'])
    @if ($items !== [])
        <ul class="fs-logos__row" data-fs-slot="items">
            @foreach ($items as $item)
                @php($link = trim((string) ($item['link'] ?? '')))
                <li class="fs-logos__item" data-fs-slot="card">
                    @if ($link !== '')
                        <a hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" class="fs-logos__link" href="{{ $link }}" title="{{ $item['name'] ?? '' }}" rel="noopener">
                            <img class="fs-logos__img" src="{{ asset($item['image']) }}" alt="{{ $item['name'] ?? '' }}" loading="lazy" decoding="async">
                        </a>
                    @else
                        <img class="fs-logos__img" src="{{ asset($item['image']) }}" alt="{{ $item['name'] ?? '' }}" title="{{ $item['name'] ?? '' }}" loading="lazy" decoding="async">
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</div>
