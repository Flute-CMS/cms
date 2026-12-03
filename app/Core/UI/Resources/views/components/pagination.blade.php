@props(['page' => 1, 'totalPages' => 1, 'href' => null, 'previousLabel' => null, 'nextLabel' => null, 'size' => null, 'summary' => null])
@php
    $page = max(1, (int) $page); $totalPages = max(1, (int) $totalPages); $from = max(1, $page - 2); $to = min($totalPages, $page + 2);
    $url = static fn (int $p) => $href ? str_replace(':page', (string) $p, $href) : null;
    $previousLabel ??= __('profile.edit.balance_history.prev');
    $nextLabel ??= __('profile.edit.balance_history.next');
    $sizeMod = in_array((string) $size, ['sm', 'md', 'lg'], true) ? ' pagination--' . $size : '';
@endphp
@if($totalPages > 1)
<nav {{ $attributes->merge(['class' => 'pagination' . $sizeMod]) }} aria-label="Pagination">@if($summary)<span class="pagination__summary">{{ $summary === true || $summary === 'true' ? $page . ' / ' . $totalPages : $summary }}</span>@endif<div class="pagination__content">
    <div class="pagination__item">@if($page > 1 && $url($page - 1))<a class="pagination__link pagination__link--nav" href="{{ $url($page - 1) }}" aria-label="{{ $previousLabel }}"><x-icon path="sl.linear.alt-arrow-left" aria-hidden="true" /></a>@else<button type="button" class="pagination__link pagination__link--nav" aria-label="{{ $previousLabel }}" disabled><x-icon path="sl.linear.alt-arrow-left" aria-hidden="true" /></button>@endif</div>
    @if($from > 1)
        <div class="pagination__item">@if($url(1))<a class="pagination__link" href="{{ $url(1) }}">1</a>@else<span class="pagination__link">1</span>@endif</div>
        @if($from > 2)<span class="pagination__ellipsis">…</span>@endif
    @endif
    @for($p = $from; $p <= $to; $p++)
        <div class="pagination__item">@if($p === $page)<span class="pagination__link" data-active="true" aria-current="page">{{ $p }}</span>@elseif($url($p))<a class="pagination__link" href="{{ $url($p) }}">{{ $p }}</a>@else<span class="pagination__link">{{ $p }}</span>@endif</div>
    @endfor
    @if($to < $totalPages)
        @if($to < $totalPages - 1)<span class="pagination__ellipsis">…</span>@endif
        <div class="pagination__item">@if($url($totalPages))<a class="pagination__link" href="{{ $url($totalPages) }}">{{ $totalPages }}</a>@else<span class="pagination__link">{{ $totalPages }}</span>@endif</div>
    @endif
    <div class="pagination__item">@if($page < $totalPages && $url($page + 1))<a class="pagination__link pagination__link--nav" href="{{ $url($page + 1) }}" aria-label="{{ $nextLabel }}"><x-icon path="sl.linear.alt-arrow-right" aria-hidden="true" /></a>@else<button type="button" class="pagination__link pagination__link--nav" aria-label="{{ $nextLabel }}" disabled><x-icon path="sl.linear.alt-arrow-right" aria-hidden="true" /></button>@endif</div>
</div></nav>
@endif
