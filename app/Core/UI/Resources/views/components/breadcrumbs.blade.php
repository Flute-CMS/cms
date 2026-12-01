@props(['items' => []])
{{-- `.breadcrumbs` on <ol>, not <nav>, so flex lays out the <li>. Microdata, not JSON-LD: `itemprop="item"` on a link yields its absolute address without knowing the site URL. --}}
@php($position = 0)
<nav {{ $attributes }} aria-label="Breadcrumb" itemscope itemtype="https://schema.org/BreadcrumbList">
    <ol class="breadcrumbs">
        @foreach($items as $item)
            @php($last = $loop->last)
            @php($linked = !$last && !empty($item['url']))
            @php($listed = $linked || $last)
            <li class="breadcrumbs__item" @if($listed) itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem" @endif>
                @if($linked)<a hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" class="breadcrumbs__link" href="{{ $item['url'] }}" itemprop="item"><span itemprop="name">{{ $item['title'] ?? '' }}</span></a>@else<span class="breadcrumbs__link" @if($last) itemprop="name" data-current="true" aria-current="page" @endif>{{ $item['title'] ?? '' }}</span>@endif
                @if($listed)<meta itemprop="position" content="{{ ++$position }}">@endif
                @if(!$last)<x-icon class="breadcrumbs__separator" path="sl.linear.alt-arrow-right" aria-hidden="true" />@endif
            </li>
        @endforeach
    </ol>
</nav>
