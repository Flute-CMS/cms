@php
    $index = $selected === null || $view === 'mine' ? false : array_search($selected->id, array_column($items->items ?? [], 'id'), true);
    $record = $selected !== null && !($standalone && $panel !== null);
    $swap = 'hx-boost="true" hx-target="#staff" hx-select="#staff" hx-swap="morph:outerHTML"';
@endphp
<div class="staff__bar staff__bar--detail">
    @if ($record)
        <a class="staff__quiet staff__back" href="{{ $to(['item' => null]) }}" {!! $swap !!}>
            <x-icon path="sl.linear.arrow-left" aria-hidden="true" />@t('staff.back')
        </a>
        @if ($index !== false)
            <span class="staff__position">
                {{ $items->total !== null
                    ? __('staff.position', ['index' => ($page - 1) * $perPage + $index + 1, 'total' => $items->total])
                    : ($page - 1) * $perPage + $index + 1 }}
            </span>
            <span class="staff__steps" {!! $swap !!}>
                @foreach (['prev' => 'sl.linear.alt-arrow-up', 'next' => 'sl.linear.alt-arrow-down'] as $step => $icon)
                    @if ($steps[$step] !== null)
                        <a class="button button--sm button--ghost button--icon-only"
                            @if ($steps[$step]['page'] === $page) hx-target="#staff-detail" hx-select="#staff-detail" @endif
                            href="{{ $to(['item' => $steps[$step]['item'], 'page' => $steps[$step]['page'] > 1 ? $steps[$step]['page'] : null]) }}"
                            aria-label="{{ __('staff.step.' . $step) }}" data-tooltip="{{ __('staff.step.' . $step) }}" data-staff-step data-no-prefetch>
                            <x-icon :path="$icon" aria-hidden="true" />
                        </a>
                    @else
                        <button type="button" class="button button--sm button--ghost button--icon-only" disabled aria-label="{{ __('staff.step.' . $step) }}">
                            <x-icon :path="$icon" aria-hidden="true" />
                        </button>
                    @endif
                @endforeach
            </span>
        @endif
    @elseif ($panel !== null)
        <a class="staff__quiet @if ($selected === null) staff__back @endif" href="{{ $to() }}" {!! $swap !!}>
            <x-icon path="sl.linear.arrow-left" aria-hidden="true" />@t($selected !== null ? 'staff.back_item' : 'staff.back')
        </a>
        @if ($selected === null)
            <span class="staff__position staff__bar-label">@t('staff.player.heading')</span>
        @endif
    @endif
</div>

@if ($record)
    @include('flute::partials.staff.item', ['item' => $selected, 'after' => $steps['next']['item'] ?? null])
@elseif ($panel !== null)
    <div class="staff__panel-body">
        @include('flute::partials.staff.strip', ['large' => true])
        @include('flute::partials.staff.tabs', ['lead' => true, 'tabs' => array_keys(array_filter(['player' => true, 'notes' => $notes !== null]))])
    </div>
@elseif ($gone)
    <div class="staff__panel-body">
        <div class="staff__empty staff__blank">
            <p class="staff__empty-title">@t('staff.gone_title')</p>
            <p class="staff__note">@t('staff.gone_text')</p>
            <a class="button button--sm button--tertiary" href="{{ $to() }}" {!! $swap !!}>@t($queue === null && $origin !== null ? 'staff.back' : 'staff.gone_back')</a>
        </div>
    </div>
@else
    <div class="staff__panel-body">
        <div class="staff__empty staff__blank">
            <p class="staff__empty-title">@t('staff.detail.none_title')</p>
            <p class="staff__note">@t($items === null ? 'staff.detail.pick_player' : 'staff.detail.pick_item')</p>
        </div>
    </div>
@endif
