@props([
    // list<array{label: string, icon?: string, href?: string, action?: string, wire?: array{surface: string, action: string, fields?: array<string, scalar>}, post?: string, fields?: array<string, scalar>, data?: array<string, string>, rowId?: int|string, params?: array, confirm?: string, confirmOk?: string, danger?: bool, external?: bool}>
    'items' => [],
    // {kind, id, label} of the record: adds "Ask Flute AI" as the last item (admin.ai only).
    'ask' => null,
    // Table/card rows: the trigger is the same icon button as the other row actions.
    'quiet' => false,
    // What the menu belongs to (a row's name): the trigger is announced as "More actions: <name>".
    'name' => null,
])
@php
    $canAsk = is_array($ask) && ai()->assistant();
@endphp
@if($items !== [] || $canAsk)
    <details @class(['flute-more', 'flute-more--row' => $quiet])>
        <summary class="{{ $quiet ? 'flute-table__row-action' : 'flute-ui-button flute-ui-button--secondary' }}" aria-label="{{ (string) $name !== '' ? __('admin.shell.ai.dock.more_for', ['name' => $name]) : __('admin.shell.ai.dock.more') }}" data-tooltip="{{ __('admin.shell.ai.dock.more') }}">
            <x-icon path="sl.linear.menu-dots" />
        </summary>
        <div class="flute-more__menu" role="menu" popover="manual">
            @foreach($items as $item)
                {{-- Browsers drop tabs, newlines and control bytes from a URL, so the scheme is read without them. --}}
                @php($href = (string) preg_replace('~[\x00-\x20]+~', '', (string) ($item['href'] ?? '')))
                @continue(preg_match('#^https?://#i', $href) !== 1 && (!empty($item['external']) || preg_match('#^[a-z][a-z0-9+.-]*:#i', $href) === 1))
                @if(!empty($item['href']))
                    <a role="menuitem" href="{{ $item['href'] }}" @if(!empty($item['external'])) target="_blank" rel="noopener noreferrer" @endif>
                        @if(!empty($item['icon']))<x-icon :path="$item['icon']" />@endif{{ __($item['label']) }}
                    </a>
                @elseif(!empty($item['wire']))
                    {{-- Posted to a wire surface that answers on its own: a block with no page behind it. --}}
                    <form method="post" class="flute-more__form" action="{{ url(route('wire.action')) . '?' . http_build_query(['_surface' => $item['wire']['surface'], '_action' => $item['wire']['action']]) }}"
                        data-wire-surface="{{ $item['wire']['surface'] }}" data-wire-action="{{ $item['wire']['action'] }}"
                        @if(!empty($item['confirm'])) data-wire-confirm="{{ __($item['confirm']) }}" @endif>
                        <input type="hidden" name="_csrf_token" value="{{ csrf_token() }}">
                        @foreach((array) ($item['wire']['fields'] ?? []) as $fieldName => $fieldValue)
                            <input type="hidden" name="{{ $fieldName }}" value="{{ $fieldValue }}">
                        @endforeach
                        <button type="submit" role="menuitem" @class(['is-danger' => !empty($item['danger'])])>
                            @if(!empty($item['icon']))<x-icon :path="$item['icon']" />@endif{{ __($item['label']) }}
                        </button>
                    </form>
                @elseif(!empty($item['post']))
                    {{-- An action of a surface, posted from a block that is not that surface's form. --}}
                    <form method="post" class="flute-more__form" action="{{ $item['post'] }}" data-flute-form="{{ $item['form'] ?? md5((string) $item['post']) }}">
                        <input type="hidden" name="x-csrf-token" value="{{ csrf_token() }}">
                        @foreach((array) ($item['fields'] ?? []) as $fieldName => $fieldValue)
                            <input type="hidden" name="{{ $fieldName }}" value="{{ $fieldValue }}">
                        @endforeach
                        <button type="submit" role="menuitem" @class(['is-danger' => !empty($item['danger'])])
                            @if(!empty($item['confirm'])) data-confirm="{{ __($item['confirm']) }}" @endif>
                            @if(!empty($item['icon']))<x-icon :path="$item['icon']" />@endif{{ __($item['label']) }}
                        </button>
                    </form>
                @elseif(!empty($item['data']))
                    {{-- Client-only item: a page script reacts to its data-* attributes. --}}
                    <button type="button" role="menuitem" @class(['is-danger' => !empty($item['danger'])])
                        @foreach($item['data'] as $dataKey => $dataValue) data-{{ $dataKey }}="{{ $dataValue }}" @endforeach>
                        @if(!empty($item['icon']))<x-icon :path="$item['icon']" />@endif{{ __($item['label']) }}
                    </button>
                @else
                    <button type="button" role="menuitem" @class(['is-danger' => !empty($item['danger'])])
                        data-flute-action="{{ $item['action'] }}"
                        @isset($item['rowId']) data-row-id="{{ $item['rowId'] }}" @endisset
                        @if(!empty($item['params'])) data-action-params='@json($item['params'])' @endif
                        @if(!empty($item['confirm'])) data-confirm="{{ __($item['confirm']) }}" @endif
                        @if(!empty($item['confirm']) && !empty($item['confirmTone'])) data-confirm-tone="{{ $item['confirmTone'] }}" @endif
                        @if(!empty($item['confirm']) && !empty($item['confirmOk'])) data-confirm-ok="{{ __($item['confirmOk']) }}" @endif>
                        @if(!empty($item['icon']))<x-icon :path="$item['icon']" />@endif{{ __($item['label']) }}
                    </button>
                @endif
            @endforeach
            @if($canAsk)
                @if($items !== [])<hr>@endif
                <button type="button" role="menuitem" data-ai-ask="{{ json_encode($ask, JSON_UNESCAPED_UNICODE) }}">
                    <x-icon path="flute.ai" />{{ __('admin.shell.ai.ask_about') }}
                </button>
            @endif
        </div>
    </details>
@endif
