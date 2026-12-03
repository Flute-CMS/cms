@php
    $cards = is_array($settings['cards'] ?? null) ? $settings['cards'] : [];
    $columns = in_array($settings['columns'] ?? '3', ['2', '3', '4'], true) ? $settings['columns'] : '3';
    $carousel = ($variant ?? 'default') === 'carousel';
@endphp
<div class="fs-feature-cards__inner">
    @include('sections::partials.head', ['settings' => $settings, 'block' => 'feature-cards'])
    @if ($cards !== [])
        <div class="fs-feature-cards__frame" @if ($carousel) data-fs-scroller @endif>
            <div class="fs-feature-cards__grid fs-feature-cards__grid--{{ $columns }}" style="--fs-cols: {{ $columns }}"
                data-fs-slot="items" @if ($carousel) data-fs-track @endif>
                @foreach ($cards as $card)
                    @php
                        $image = trim((string) ($card['image'] ?? ''));
                        $link = trim((string) ($card['link'] ?? ''));
                        $tag = $link !== '' ? 'a' : 'div';
                    @endphp
                    <{{ $tag }} class="fs-feature-cards__card {{ $image !== '' ? 'fs-feature-cards__card--art' : '' }}"
                        data-fs-slot="card" @if ($link !== '') href="{{ $link }}" hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" @endif>
                        @if ($image !== '')
                            @php($focus = media_focus($image))
                            <img class="fs-feature-cards__img" src="{{ asset($image) }}" alt="" loading="lazy" decoding="async"
                                @if ($focus !== '') style="object-position: {{ $focus }}" @endif>
                        @endif
                        <div class="fs-feature-cards__body">
                            <h3 class="fs-feature-cards__card-title">
                                @if (!empty($card['icon']) && $image === '')
                                    <x-icon path="{{ $card['icon'] }}" class="fs-feature-cards__icon" aria-hidden="true" />
                                @endif
                                <span>{{ $card['title'] ?? '' }}</span>
                            </h3>
                            @if (!empty($card['text']))
                                <p class="fs-feature-cards__card-text">{{ $card['text'] }}</p>
                            @endif
                        </div>
                    </{{ $tag }}>
                @endforeach
            </div>
            @if ($carousel)
                @include('sections::partials.arrows')
            @endif
        </div>
    @endif
</div>
