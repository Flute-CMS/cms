@php
    $fresh = ['page' => null, 'item' => null];
    $applied = $query === '' ? [] : [['label' => __('staff.applied.search', ['term' => $query]), 'href' => $to(['q' => null] + $fresh)]];
    foreach ($filters as $filter) {
        $value = $filter->accept($chosen[$filter->key] ?? null);
        if ($value !== $filter->default) {
            $applied[] = [
                'label' => __($filter->type === \Flute\Core\Moderation\Values\InboxFilter::TOGGLE ? $filter->label : ($filter->options[$value] ?? $filter->label)),
                'href' => $to(['f' => array_diff_key($chosen, [$filter->key => true])] + $fresh),
            ];
        }
    }
    foreach ($narrow as $one) {
        $applied[] = ['label' => __('staff.only.' . $one), 'href' => $to(['only' => array_fill_keys(array_diff($narrow, [$one]), 1)] + $fresh)];
    }
    if ($staff > 0) {
        $applied[] = ['label' => $members[$staff] ?? $authors[$staff]['name'] ?? '#' . $staff, 'href' => $to(['staff' => null] + $fresh)];
    }
    if ($pickedIds !== []) {
        $applied[] = ['label' => __('staff.bulk.picked'), 'href' => $to(['picked' => null] + $fresh)];
    }
    if ($everyones) {
        $applied[] = ['label' => __('staff.claim.all_applied'), 'href' => $to(['claims' => null] + $fresh)];
    }
    $own = count($narrow) + ($everyones ? 1 : 0);
    $heading = match (true) {
        $source !== null => __($source->label()),
        $view === 'mine' => __('staff.claim.view'),
        $team !== null => __('staff.team.view'),
        $list !== null => __($list->label()),
        $activity !== null && count($activities) > 1 => __($activity->label()),
        default => __('staff.views.activity'),
    };
    $home = $team ?? $source ?? $list;
    // What the list holds, not what the queue holds: records colleagues work are named beside it.
    $total = $source ? (int) $items->total : ($view === 'mine' ? $working : 0);
    $swap = 'hx-boost="true" hx-target="#staff" hx-select="#staff" hx-swap="morph:outerHTML"';
@endphp
<div class="staff__bar">
    <h2 class="staff__heading">{{ $heading }}</h2>
    @if ($total > 0)
        <span class="staff__total">{{ $total }}</span>
    @endif

    @if ($team !== null && count($members) > 1)
        <div class="staff__tools">
            <button type="button" class="button button--sm button--tertiary staff__filter-open" data-dropdown-open="staff-filter" aria-haspopup="dialog" aria-expanded="false"
                aria-label="{{ __('staff.tools.filter') }}">
                <x-icon path="sl.linear.filter" aria-hidden="true" /><span class="staff__tool-label">@t('staff.tools.filter')</span>@if ($staff > 0)<span class="staff__count">1</span>@endif
            </button>
            <div class="popover staff-filter" data-dropdown="staff-filter" data-dropdown-placement="bottom-end" role="dialog" aria-label="{{ __('staff.tools.filter') }}">
                <form class="staff-filter__form" method="get" action="{{ url('staff') }}" data-staff-filters {!! $swap !!}>
                    <input type="hidden" name="view" value="team">
                    <input type="hidden" name="source" value="{{ $team->key() }}">
                    <div class="staff-filter__field">
                        <span class="staff__subheading" id="staff-f-staff-label">@t('staff.team.member')</span>
                        <x-fields.select name="staff" id="staff-f-staff" aria-labelledby="staff-f-staff-label" :searchable="false"
                            :options="['0' => __('staff.team.everyone')] + $members" :value="(string) $staff" />
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>

@if ($source && ($items->items !== [] || $applied !== []) || $list !== null && $filters !== [])
    <div class="staff__filterbar">
        @if ($source)
            <form class="staff__search" id="staff-search" method="get" action="{{ url('staff') }}" role="search" {!! $swap !!}>
                @include('flute::partials.staff.keep', ['keep' => ['f', 'sort', 'only', 'claims']])
                <x-search-field name="q" id="staff-q" :value="$query" fullWidth aria-label="{{ __('staff.inbox.search') }}"
                    placeholder="{{ __('staff.inbox.search') }}" />
            </form>
            <div class="staff__tools">
                <button type="button" class="button button--sm button--tertiary staff__filter-open" data-dropdown-open="staff-filter" aria-haspopup="dialog" aria-expanded="false"
                    aria-label="{{ __('staff.tools.filter') }}">
                    <x-icon path="sl.linear.filter" aria-hidden="true" /><span class="staff__tool-label">@t('staff.tools.filter')</span>@if ($own > 0)<span class="staff__count">{{ $own }}</span>@endif
                </button>
                <div class="popover staff-filter" data-dropdown="staff-filter" data-dropdown-placement="bottom-end" role="dialog" aria-label="{{ __('staff.tools.filter') }}">
                    <form class="staff-filter__form" method="get" action="{{ url('staff') }}" data-staff-filters {!! $swap !!}>
                        @include('flute::partials.staff.keep', ['keep' => ['f', 'sort', 'q']])
                        <div class="staff-filter__field">
                            <span class="staff__subheading" id="staff-f-claims-label">@t('staff.claim.show')</span>
                            <x-fields.button-group name="claims" :options="['free' => __('staff.claim.free'), 'all' => __('staff.claim.all')]"
                                :value="$everyones ? 'all' : 'free'" size="sm" required aria-labelledby="staff-f-claims-label" />
                        </div>
                        <div class="staff-filter__field">
                            <span class="staff__subheading">@t('staff.tools.only')</span>
                            <div class="staff-filter__toggles">
                                <x-toggle-button name="only[urgent]" value="1" size="sm" :selected="in_array('urgent', $narrow, true)">@t('staff.only.urgent')</x-toggle-button>
                                <x-toggle-button name="only[overdue]" value="1" size="sm" :selected="in_array('overdue', $narrow, true)">@t('staff.only.overdue')</x-toggle-button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        @endif
        @if ($filters !== [])
            <form class="staff__filters" method="get" action="{{ url('staff') }}" data-staff-filters {!! $swap !!}>
                @include('flute::partials.staff.keep', ['keep' => ['sort', 'q', 'only', 'claims']])
                @include('flute::partials.staff.filter-fields')
            </form>
        @endif
        @if ($bulk !== [] || $source && count($items->items) > 1)
            <div class="staff__listhead">
                @if ($bulk !== [])
                    <div class="staff__pick-all">
                        <x-fields.checkbox name="pick-all" id="staff-pick-all" data-staff-check-all autocomplete="off" :label="__('staff.bulk.all')" />
                    </div>
                @endif
                @if ($source && count($items->items) > 1)
                    <a class="staff__quiet staff__sort" href="{{ $to(['sort' => $newest ? null : 'new'] + $fresh) }}" data-tooltip="{{ __('staff.sort.hint') }}">
                        <x-icon path="sl.linear.sort-vertical" aria-hidden="true" /><span>@t($newest ? 'staff.sort.new' : 'staff.sort.old')</span>
                    </a>
                @endif
            </div>
        @endif
    </div>
@endif

@if ($foreign > 0 && $applied === [])
    <p class="staff__applied">
        <a class="staff__quiet" href="{{ $to(['claims' => 'all'] + $fresh) }}" title="{{ __('staff.claim.colleagues_hint') }}" {!! $swap !!}>{{ __('staff.claim.colleagues', ['count' => $foreign]) }}</a>
    </p>
@endif

@if ($applied !== [])
    <p class="staff__applied" aria-label="{{ __('staff.applied.label') }}">
        @foreach ($applied as $one)
            <a class="staff__applied-chip" href="{{ $one['href'] }}" title="{{ __('staff.applied.remove') }}">
                <span>{{ $one['label'] }}</span><x-icon path="tb.outline.x" aria-hidden="true" />
            </a>
        @endforeach
        <a class="staff__quiet" href="{{ $to(['view' => $view, 'source' => $home?->key(), 'sort' => $newest ? 'new' : null], []) }}">@t('staff.inbox.reset')</a>
    </p>
@endif
