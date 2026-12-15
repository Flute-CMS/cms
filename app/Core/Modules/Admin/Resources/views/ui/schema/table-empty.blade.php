@php
    /** @var string $emptyText */
    $emptyText = $emptyText ?? 'No records found.';
    $emptyHint = $emptyHint ?? null;
    $emptyIcon = $emptyIcon ?? 'sl.linear.inbox';
    $emptyHintParams = $emptyHintParams ?? [];
    // Set only when the table is empty because of a search or filter rather than
    // because there is nothing to show — then the way out is clearing the query.
    $emptyResetHref = $emptyResetHref ?? null;
    // Teaching empty state: a primary page action (['label', 'icon', and one of 'action' | 'surface' (opens
    // that registered modal, e.g. the create form; 'rowId' names its record) | 'href'])
    // and/or a docs link, set via Table::prop('emptyAction' / 'emptyDocs').
    $emptyAction = $emptyAction ?? null;
    $emptyDocs = $emptyDocs ?? null;
    // A second way to fill the list, e.g. a ready-made set elsewhere: ['label', 'href', 'icon'?].
    $emptyLink = $emptyLink ?? null;
@endphp
<div class="flute-empty-state" data-flute-table-empty>
    <span class="flute-empty-state__icon"><x-icon :path="$emptyIcon" /></span>
    <p class="flute-empty-state__title">{{ __($emptyText) }}</p>
    @if($emptyHint)
        <p class="flute-empty-state__desc">{{ __($emptyHint, $emptyHintParams) }}</p>
    @endif
    @if($emptyAction || $emptyDocs || $emptyLink)
        <div class="flute-empty-state__actions">
            @if($emptyAction)
                @if(!empty($emptyAction['href']))
                    <a class="flute-ui-button flute-ui-button--primary" href="{{ $emptyAction['href'] }}">
                        <x-icon :path="$emptyAction['icon'] ?? 'sl.linear.add-circle'" />
                        <span>{{ __($emptyAction['label']) }}</span>
                    </a>
                @else
                    <button type="button" class="flute-ui-button flute-ui-button--primary"
                        @if(!empty($emptyAction['surface']))
                            data-flute-surface-open="{{ $emptyAction['surface'] }}" data-surface-params='@json(['type' => 'modal'])'
                            @isset($emptyAction['rowId']) data-row-id="{{ $emptyAction['rowId'] }}" @endisset
                        @else
                            data-flute-action="{{ $emptyAction['action'] }}"
                        @endif>
                        <x-icon :path="$emptyAction['icon'] ?? 'sl.linear.add-circle'" />
                        <span>{{ __($emptyAction['label']) }}</span>
                    </button>
                @endif
            @endif
            @if(!empty($emptyLink['href']))
                <a class="flute-ui-button flute-ui-button--secondary" href="{{ $emptyLink['href'] }}">
                    <x-icon :path="$emptyLink['icon'] ?? 'sl.linear.download-minimalistic'" />
                    <span>{{ __($emptyLink['label']) }}</span>
                </a>
            @endif
            @if($emptyDocs)
                <a class="flute-ui-button flute-ui-button--ghost" href="{{ $emptyDocs }}" target="_blank" rel="noopener">
                    <x-icon path="sl.linear.document-text" />
                    <span>{{ __('admin.empty.docs') }}</span>
                </a>
            @endif
        </div>
    @endif
    @if($emptyResetHref)
        <div class="flute-empty-state__actions">
            {{-- data-flute-boost: reload just this table fragment, like pagination
                 and sort links, instead of a full screen swap. --}}
            <a
                class="flute-ui-button flute-ui-button--secondary"
                href="{{ $emptyResetHref }}"
                data-flute-boost
            >
                <x-icon path="sl.linear.restart" />
                <span>{{ __('admin.filters.reset') }}</span>
            </a>
        </div>
    @endif
</div>
