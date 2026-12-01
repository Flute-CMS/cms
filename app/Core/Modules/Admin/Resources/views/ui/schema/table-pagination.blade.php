@php
    /** @var \Flute\Admin\UI\Table\Table $component */
    /** @var callable $link */
    /** @var int $page */
    /** @var int $pageCount */
    /** @var int $total */

    $perPage = $component->getState()->perPage();
    $from = $total === 0 ? 0 : ($page - 1) * $perPage + 1;
    $to = min($total, $page * $perPage);

    // "1 284", not "1284": grouped the way the admin's locale writes numbers.
    $locale = app()->getLang();
    $fmt = class_exists(\NumberFormatter::class) ? new \NumberFormatter($locale, \NumberFormatter::DECIMAL) : null;
    $num = static fn (int $n): string => $fmt !== null ? (string) $fmt->format($n) : number_format($n, 0, '', ' ');

    // Kit window: first, last, and a run around the current page; the gaps
    // collapse into a single ellipsis each so the control never grows with the
    // dataset.
    $window = [];
    foreach (range(1, $pageCount) as $n) {
        if ($n === 1 || $n === $pageCount || abs($n - $page) <= 1) {
            $window[] = $n;
        }
    }

    $items = [];
    $previous = 0;
    foreach ($window as $n) {
        if ($previous !== 0 && $n - $previous > 1) {
            $items[] = null;
        }
        $items[] = $n;
        $previous = $n;
    }

    $perPageOptions = [25, 50, 100];
    // A size switch only matters once there is more than the smallest page.
    $showPerPage = $total > $perPageOptions[0];
@endphp
<div class="flute-pagination">
    <p class="flute-pagination__summary">
        @if($pageCount > 1)
            {{ __('admin.pager.range', ['from' => $num($from), 'to' => $num($to), 'total' => $num($total)]) }}
        @else
            {{ __('admin.pager.total', ['total' => $num($total)]) }}
        @endif
    </p>

    @if($showPerPage || $pageCount > 1)
        <div class="flute-pagination__controls">
            @if($showPerPage)
                {{-- data-select: FluteSelect keeps the native element (and its data-href options) as the no-JS fallback. --}}
                <select
                    class="flute-pagination__size"
                    data-flute-per-page
                    data-select
                    data-mode="static"
                    data-searchable="false"
                    data-positioning="dropdown"
                    aria-label="{{ __('def.records_per_page') }}"
                >
                    @foreach($perPageOptions as $option)
                        <option
                            value="{{ $option }}"
                            data-href="{{ $link($component->paginationQuery(['page' => 1, 'per_page' => $option])) }}"
                            @if($option === $perPage) selected @endif
                        >{{ __('admin.pager.per_page', ['count' => $option]) }}</option>
                    @endforeach
                </select>
            @endif

            @if($pageCount > 1)
                <nav class="flute-pagination__content" aria-label="{{ __('def.pagination') }}">
                    <a
                        class="flute-pagination__link flute-pagination__link--nav"
                        aria-label="{{ __('def.previous') }}"
                        @if($page > 1) href="{{ $link($component->paginationQuery(['page' => $page - 1])) }}" rel="prev" @else aria-disabled="true" @endif
                    >
                        <x-icon path="sl.linear.alt-arrow-left" />
                    </a>

                    @foreach($items as $item)
                        @if($item === null)
                            <span class="flute-pagination__ellipsis" aria-hidden="true">…</span>
                        @else
                            <a
                                class="flute-pagination__link"
                                href="{{ $link($component->paginationQuery(['page' => $item])) }}"
                                @if($item === $page) data-active="true" aria-current="page" @endif
                            >{{ $num($item) }}</a>
                        @endif
                    @endforeach

                    <span class="flute-pagination__position">{{ __('admin.pager.page_of', ['page' => $num($page), 'pages' => $num($pageCount)]) }}</span>

                    <a
                        class="flute-pagination__link flute-pagination__link--nav"
                        aria-label="{{ __('def.next') }}"
                        @if($page < $pageCount) href="{{ $link($component->paginationQuery(['page' => $page + 1])) }}" rel="next" @else aria-disabled="true" @endif
                    >
                        <x-icon path="sl.linear.alt-arrow-right" />
                    </a>
                </nav>
            @endif
        </div>
    @endif
</div>
