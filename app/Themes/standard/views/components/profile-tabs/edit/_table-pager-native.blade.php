@php
    /**
     * Finance table pager (setPage). Needs $wireSurface, $page, $totalPages.
     * The current page is a span (kit styles a disabled button as faded, not active).
     */
    $from = max(1, $page - 2);
    $to = min($totalPages, $page + 2);
    $prevLabel = __('profile.edit.balance_history.prev');
    $nextLabel = __('profile.edit.balance_history.next');
@endphp

<nav class="pagination bh-pager" data-wire-pager="{{ $wireSurface }}" aria-label="Pagination">
    <div class="pagination__content">
        @if ($page > 1)
            <x-wire.action surface="{{ $wireSurface }}" action="setPage" :params="['page' => $page - 1]"
                class="pagination__link pagination__link--nav" aria-label="{{ $prevLabel }}">‹</x-wire.action>
        @else
            <button type="button" class="pagination__link pagination__link--nav" aria-label="{{ $prevLabel }}" disabled>‹</button>
        @endif

        @if ($from > 1)
            <x-wire.action surface="{{ $wireSurface }}" action="setPage" :params="['page' => 1]" class="pagination__link">1</x-wire.action>
            @if ($from > 2)
                <span class="pagination__ellipsis" aria-hidden="true">…</span>
            @endif
        @endif

        @for ($p = $from; $p <= $to; $p++)
            @if ($p === $page)
                <span class="pagination__link" data-active="true" aria-current="page">{{ $p }}</span>
            @else
                <x-wire.action surface="{{ $wireSurface }}" action="setPage" :params="['page' => $p]" class="pagination__link">{{ $p }}</x-wire.action>
            @endif
        @endfor

        @if ($to < $totalPages)
            @if ($to < $totalPages - 1)
                <span class="pagination__ellipsis" aria-hidden="true">…</span>
            @endif
            <x-wire.action surface="{{ $wireSurface }}" action="setPage" :params="['page' => $totalPages]" class="pagination__link">{{ $totalPages }}</x-wire.action>
        @endif

        @if ($page < $totalPages)
            <x-wire.action surface="{{ $wireSurface }}" action="setPage" :params="['page' => $page + 1]"
                class="pagination__link pagination__link--nav" aria-label="{{ $nextLabel }}">›</x-wire.action>
        @else
            <button type="button" class="pagination__link pagination__link--nav" aria-label="{{ $nextLabel }}" disabled>›</button>
        @endif
    </div>
</nav>
