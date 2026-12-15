@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $table = (string) $component->getProp('table', '');
    $filter = (string) $component->getProp('filter', '');
    $tabs = (array) $component->getProp('tabs', []);
    $query = request()->query->all();
    $filtersParam = $table . '_filters';
    $currentFilters = (array) ($query[$filtersParam] ?? []);
    $active = (string) ($component->getProp('active') ?? $currentFilters[$filter] ?? '');
@endphp
{{-- Without tabs the element stays, hidden: a reload after the first or the last record has a place to land. --}}
<nav
    class="flute-list-tabs"
    aria-label="{{ __('admin.tabs.list') }}"
    @if($tabs === []) hidden @endif
    @if($component->getId()) data-flute-component="{{ $component->getId() }}" @endif
    data-flute-list-tabs
    data-tabs-target="{{ $table }}"
>
    @include('admin::ui.schema.partials.strip-step', ['dir' => 'prev'])
    <div class="flute-list-tabs__scroll">
    @foreach($tabs as $tab)
        @php
            $value = (string) ($tab['value'] ?? '');
            $q = $query;
            $qf = (array) ($q[$filtersParam] ?? []);
            unset($qf[$filter], $q[$table . '_page']);
            if ($value !== '') {
                $qf[$filter] = $value;
            }
            if ($qf === []) {
                unset($q[$filtersParam]);
            } else {
                $q[$filtersParam] = $qf;
            }
            $href = url(request()->getPathInfo()) . ($q !== [] ? '?' . http_build_query($q) : '');
        @endphp
        <a
            class="flute-list-tabs__tab @if($active === $value) is-active @endif"
            href="{{ $href }}"
            @if($active === $value) aria-current="page" @endif
            @if(!empty($tab['hint'])) title="{{ __((string) $tab['hint']) }}" @endif
        >
            <span>{{ __((string) ($tab['label'] ?? '')) }}</span>
            @if(array_key_exists('count', $tab) && $tab['count'] !== null)
                <span class="flute-list-tabs__count">{{ $tab['count'] }}</span>
            @endif
            @if($active === $value)<span class="flute-list-tabs__ink" aria-hidden="true"></span>@endif
        </a>
    @endforeach
    </div>
    @include('admin::ui.schema.partials.strip-step', ['dir' => 'next'])
</nav>
