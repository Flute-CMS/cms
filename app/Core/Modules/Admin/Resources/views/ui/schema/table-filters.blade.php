    {{-- One GET form for search and filters; the form action must not point at the fragment route. --}}
    @if(count($filters) > 0 || count($component->searchableColumns()) > 0)
    <form class="flute-table__toolbar" method="get" action="{{ $basePath }}" data-flute-filter-form>
        @if($state->sort())<input type="hidden" name="{{ $ns }}_sort" value="{{ $state->sort() }}">@endif
        <input type="hidden" name="{{ $ns }}_dir" value="{{ $state->direction() }}">
        <input type="hidden" name="{{ $ns }}_per_page" value="{{ $state->perPage() }}">
        {{-- Filters with no control here ride along hidden, so search and sort keep them. --}}
        @php $shownFilters = array_map(static fn($f) => $f->key(), $filters); @endphp
        @foreach($state->filters() as $stateKey => $stateValue)
            @if(!in_array($stateKey, $shownFilters, true) && $stateValue !== '' && $stateValue !== null)
                <input type="hidden" name="{{ $ns }}_filters[{{ $stateKey }}]" value="{{ $stateValue }}">
            @endif
        @endforeach
        <div class="flute-table__filters">
            <label class="flute-table__filter flute-table__search" data-filter="q">
                <span class="flute-table__filter-label">{{ __('def.search') }}</span>
                <span class="flute-table__search-control">
                    <input
                        type="search"
                        name="{{ $ns }}_q"
                        value="{{ $searchVal }}"
                        class="flute-table__search-input"
                        placeholder="{{ __((string) ($component->getProp('searchPlaceholder') ?: 'def.search_placeholder')) }}"
                        aria-label="{{ __('def.search') }}"
                        autocomplete="off"
                    >
                    <button type="submit" class="flute-table__search-btn" aria-label="{{ __('def.search') }}">
                        <x-icon path="sl.linear.magnifer" />
                    </button>
                </span>
            </label>

            @php
                $activeCount = count(array_filter(
                    $shownFilters,
                    static fn (string $k): bool => ($state->filters()[$k] ?? '') !== '' && ($state->filters()[$k] ?? null) !== null,
                ));
            @endphp
            <div class="flute-table__phone-tools" hidden>
                @if(count($filters) > 0)
                    <button type="button" class="flute-table__phone-btn" data-flute-filter-sheet-open aria-expanded="false">
                        <x-icon path="sl.linear.tuning-2" />
                        <span>{{ __('admin.pager.filters') }}</span>
                        @if($activeCount > 0)<span class="flute-table__phone-count">{{ $activeCount }}</span>@endif
                    </button>
                @endif
                @include('admin::ui.schema.table-sort', ['component' => $component, 'link' => $link])
            </div>
            @if(count($filters) > 0)
                <div class="flute-table__sheet-backdrop" data-flute-filter-sheet-close hidden></div>
                <div class="flute-table__sheet" role="group" aria-label="{{ __('admin.pager.filters') }}">
                <div class="flute-table__sheet-head" hidden>
                    <span>{{ __('admin.pager.filters') }}</span>
                    <button type="button" class="flute-table__sheet-done" data-flute-filter-sheet-close>{{ __('admin.pager.done') }}</button>
                </div>
                @foreach($filters as $filter)
                    @php
                        $fkey   = $filter->key();
                        $fval   = (string) ($state->filters()[$fkey] ?? '');
                        $fctrl  = $filter->controlType();
                        $fopts  = (array) $filter->getProp('options', []);
                        $fname  = $ns . '_filters[' . $fkey . ']';
                        $fempty = __((string) $filter->getProp('emptyLabel', 'def.all'));
                    @endphp
                    @php
                        // A remote filter fetches its options from the select
                        // registry as you type; only the active value is printed.
                        $fremote = $filter->remoteAlias();
                        $fremoteAttrs = [];
                        $fremoteMeta = [];
                        if ($fremote !== null && \Flute\Admin\UI\Support\RemoteSelect::isAvailable($fremote)) {
                            $fremoteAttrs = \Flute\Admin\UI\Support\RemoteSelect::attributes($fremote, $filter->remoteOptions());
                            $fopts = [];
                            foreach (\Flute\Admin\UI\Support\RemoteSelect::preload($fremote, $fval, $filter->remoteOptions()) as $preValue => $preMeta) {
                                $fopts[$preValue] = (string) ($preMeta['text'] ?? $preValue);
                                $fremoteMeta[(string) $preValue] = $preMeta;
                            }
                        }
                    @endphp
                    <label class="flute-table__filter" data-filter="{{ $fkey }}">
                        <span class="flute-table__filter-label">{{ __($filter->getProp('label')) }}</span>
                        @if($fctrl === 'select')
                            <select
                                name="{{ $fname }}"
                                data-flute-filter
                                data-select
                                @if($fremoteAttrs === []) data-searchable="auto" @endif
                                @foreach($fremoteAttrs as $attrName => $attrValue) {{ $attrName }}="{{ $attrValue }}" @endforeach
                            >
                                <option value="">{{ $fempty }}</option>
                                @foreach($fopts as $optValue => $optLabel)
                                    <option
                                        value="{{ $optValue }}"
                                        @if(isset($fremoteMeta[(string) $optValue])) data-data="{{ json_encode($fremoteMeta[(string) $optValue], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}" @endif
                                        @if((string) $optValue === $fval) selected @endif
                                    >{{ $optLabel }}</option>
                                @endforeach
                            </select>
                        @elseif($fctrl === 'bool')
                            <select name="{{ $fname }}" data-flute-filter data-select data-searchable="auto">
                                <option value="">{{ $fempty }}</option>
                                <option value="1" @if($fval === '1') selected @endif>{{ __('def.yes') }}</option>
                                <option value="0" @if($fval === '0') selected @endif>{{ __('def.no') }}</option>
                            </select>
                        @else
                            <input type="text" name="{{ $fname }}" value="{{ $fval }}" data-flute-filter>
                        @endif
                    </label>
                @endforeach
                </div>
            @endif
            {{-- The first column names the row and stays; the choice lives in the browser (admin-tables-resize.js). --}}
            @php $pickable = array_slice(array_values(array_filter($columns ?? [], static fn ($c): bool => (string) $c->getProp('label') !== '' && !$c->getProp('extra'))), 1); @endphp
            @if(count($pickable) >= 4 && $component->getCardView() === null)
                <details class="flute-more flute-table__columns" data-flute-columns>
                    <summary class="flute-ui-button flute-ui-button--ghost flute-ui-button--sm">
                        <x-icon path="sl.linear.tuning-2" />
                        <span class="flute-ui-button__label">{{ __('admin.table.columns') }}</span>
                    </summary>
                    <div class="flute-more__menu" role="menu" popover="manual">
                        @foreach($pickable as $pick)
                            <button type="button" role="menuitemcheckbox" aria-checked="true" data-flute-col-toggle="{{ $pick->key() }}">
                                <x-icon path="sl.linear.unread" />
                                <span>{{ __($pick->getProp('label')) }}</span>
                            </button>
                        @endforeach
                        <hr>
                        <button type="button" role="menuitem" data-flute-col-reset>{{ __('admin.table.reset_view') }}</button>
                    </div>
                </details>
            @endif
        </div>
    </form>
    @elseif(isset($link))
        <div class="flute-table__toolbar flute-table__toolbar--phone" hidden>
            <div class="flute-table__phone-tools" hidden>
                @include('admin::ui.schema.table-sort', ['component' => $component, 'link' => $link])
            </div>
        </div>
    @endif
