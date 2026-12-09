@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
    $tabs = $component->getChildren();
    // layout=side: the tab list becomes a vertical rail beside the panels, so a
    // record with many sections (module tabs) scrolls its own rail instead of
    // pushing a horizontal strip out of the viewport. `aside`/`asideExtra` are
    // pre-rendered markup slots above and below that rail; a tab's `group`
    // prop puts a caption above it there.
    $side = $component->getProp('layout') === 'side';
    $aside = (string) $component->getProp('aside', '');
    $asideExtra = (string) $component->getProp('asideExtra', '');
    // `search` (a placeholder) is for a rail of many sections: a filter above it, and on a narrow column the rail
    // folds behind a button naming the open tab. In such a rail a tab with `fold` stands after the others
    // under one collapsed row named by `foldLabel` — sections with nothing in them yet.
    $search = $side ? (string) $component->getProp('search', '') : '';
    $folded = $search !== '' ? array_filter($tabs, static fn ($tab): bool => (bool) $tab->getProp('fold')) : [];
    $uid = $component->getId() ?: uniqid('tabs-');
@endphp
<div
    class="flute-tabs @if($side) flute-tabs--side @endif @if($search !== '') flute-tabs--pick @endif"
    data-flute-tabs
    @if($component->getProp('remember') === false) data-flute-tabs-forget @endif
    @if($component->getId()) data-flute-component="{{ $component->getId() }}" @endif
>
    <div class="flute-tabs__rail">
        @if($search !== '')
            <button type="button" class="flute-tabs__picker" data-flute-settings-picker aria-expanded="false">
                <span class="flute-tabs__picker-label" data-flute-settings-picker-label>{{ isset($tabs[0]) ? __($tabs[0]->getProp('label', '')) : '' }}</span>
                <x-icon path="sl.linear.alt-arrow-down" class="flute-tabs__picker-chev" />
            </button>
            <label class="flute-tabs__search">
                <x-icon path="sl.linear.magnifer" />
                <input type="search" data-flute-tabs-search autocomplete="off" placeholder="{{ __($search) }}" aria-label="{{ __($search) }}">
            </label>
        @endif

        @if($aside !== ''){!! $aside !!}@endif

        <div class="flute-tabs__list" role="tablist" aria-orientation="{{ $side ? 'vertical' : 'horizontal' }}">
            @foreach($tabs as $i => $tab)
                @continue(isset($folded[$i]))
                @if($side && $tab->getProp('group'))
                    <span class="flute-tabs__group" role="presentation">{{ __($tab->getProp('group')) }}</span>
                @endif
                @include('admin::ui.schema.partials.tab-button', ['tab' => $tab, 'i' => $i, 'uid' => $uid])
            @endforeach
            @if($folded !== [])
                <details class="flute-tabs__fold" data-flute-tabs-fold>
                    <summary class="flute-tabs__fold-summary">
                        <span class="flute-tabs__tab-label">{{ __((string) $component->getProp('foldLabel', '')) }}</span>
                        <span class="flute-tabs__tab-count">{{ count($folded) }}</span>
                        <x-icon path="sl.linear.alt-arrow-down" class="flute-tabs__fold-chev" />
                    </summary>
                    @foreach($folded as $i => $tab)
                        @include('admin::ui.schema.partials.tab-button', ['tab' => $tab, 'i' => $i, 'uid' => $uid])
                    @endforeach
                </details>
            @endif
            @if($search !== '')
                <p class="flute-tabs__none" data-flute-tabs-none hidden>{{ __('def.nothing_found') }}</p>
            @endif
        </div>

        @if($asideExtra !== ''){!! $asideExtra !!}@endif
    </div>

    @include('admin::ui.schema.partials.tab-restore')
    <div class="flute-tabs__panels">
        @foreach($tabs as $i => $tab)
            <div
                class="flute-tabs__panel @if($i !== 0) is-hidden @endif"
                data-flute-tab-panel="{{ $tab->getProp('key') ?? $i }}"
                id="{{ $uid }}-panel-{{ $i }}"
                role="tabpanel"
                aria-labelledby="{{ $uid }}-tab-{{ $i }}"
            >
                @foreach($tab->getChildren() as $child)
                    {!! $render($child) !!}
                @endforeach
            </div>
        @endforeach
    </div>
</div>
