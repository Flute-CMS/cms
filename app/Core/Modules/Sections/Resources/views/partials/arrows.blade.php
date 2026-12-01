{{-- Prev/next for a horizontal card row ([data-fs-scroller]); layout.js shows them only when the row overflows. --}}
<div class="fs-arrows" data-fs-arrows hidden>
    <button type="button" class="fs-arrows__btn" data-fs-scroll="-1" aria-label="{{ __('sections.catalog.scroll_prev') }}">
        <x-icon path="sl.linear.alt-arrow-left" aria-hidden="true" />
    </button>
    <button type="button" class="fs-arrows__btn" data-fs-scroll="1" aria-label="{{ __('sections.catalog.scroll_next') }}">
        <x-icon path="sl.linear.alt-arrow-right" aria-hidden="true" />
    </button>
</div>
