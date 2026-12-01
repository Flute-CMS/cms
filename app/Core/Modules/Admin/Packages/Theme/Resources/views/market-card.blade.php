@php
    /** @var array<string, mixed> $row normalized catalogue theme */
    $images = array_slice((array) ($row['images'] ?? []), 0, 5);
    $href = \Flute\Admin\Packages\Theme\Pages\ThemeMarketPage::url((string) $row['slug']);
@endphp
<a class="th-card th-card--market" href="{{ $href }}">
    <span class="th-card__preview" @if(count($images) > 1) data-mp-scrub @endif>
        @forelse($images as $i => $image)
            <img src="{{ $image }}" alt="" loading="lazy" decoding="async" @class(['is-shown' => $i === 0])>
        @empty
            <span class="th-card__word">{{ $row['name'] }}</span>
        @endforelse
        @if(count($images) > 1)
            <span class="th-card__dots" aria-hidden="true">
                @foreach($images as $image)<span></span>@endforeach
            </span>
        @endif
    </span>
    <span class="th-card__body">
        <span class="th-card__name">{{ $row['name'] }} @include('admin-marketplace::partials.state', ['row' => $row])</span>
        <span class="th-card__meta">
            @if(!empty($row['author']))<span>{{ $row['author'] }}</span>@endif
            <span @class(['is-paid' => !empty($row['isPaid'])])>
                {{ !empty($row['isPaid']) ? ($row['price'] !== '' ? $row['price'] : __('admin-marketplace.labels.paid')) : __('admin-marketplace.labels.free') }}
            </span>
            @if(!empty($row['demoUrl']))<span>{{ __('admin-marketplace.labels.has_demo') }}</span>@endif
        </span>
    </span>
</a>
