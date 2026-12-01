{{-- Staff notes panel: $notes = [subjects => type => key, rows => type => notes], $people = authors by id.
     Also the answer to add/remove a note ($oob: the tab count rides along). --}}
@php
    $subjects = $notes['subjects'];
    $both = count($subjects) > 1;
    $total = array_sum(array_map('count', $notes['rows']));
    $noteTo = $noteTo ?? array_key_first($subjects);
    $carry = ['item' => $subjects['item'] ?? '', 'player' => $subjects['player'] ?? ''];
    $tallies = [];
    foreach ($subjects as $type => $key) {
        $tallies[$type . ':' . $key] = count($notes['rows'][$type] ?? []);
    }
@endphp
<div class="staff-notes" id="staff-notes" data-staff-notes="{{ json_encode($tallies) }}">
    @if ($total === 0)
        <p class="staff__note">@t('staff.notes.empty')</p>
    @endif
    @foreach ($notes['rows'] as $type => $list)
        @continue($list === [])
        @if ($both && $type === 'player' && count($list) > 3)
            <x-disclosure :label="__('staff.notes.about_player') . ' · ' . count($list)" class="staff-player__section">
                @include('flute::partials.staff.notes-list')
            </x-disclosure>
        @else
            @if ($both)
                <h3 class="staff__subheading">@t('staff.notes.about_' . $type)</h3>
            @endif
            @include('flute::partials.staff.notes-list')
        @endif
    @endforeach

    <form class="staff-notes__form" method="post" action="{{ url('staff/notes') }}" data-staff-note-form
        hx-post="{{ url('staff/notes') }}" hx-target="#staff-notes" hx-swap="outerHTML" hx-select="unset" hx-disinherit="*">
        <input type="hidden" name="item" value="{{ $carry['item'] }}">
        <input type="hidden" name="player" value="{{ $carry['player'] }}">
        <x-fields.textarea name="text" id="staff-note-text" rows="3" fullWidth :value="$draft ?? ''" :error="$error ?? null"
            placeholder="{{ __('staff.notes.placeholder') }}" aria-label="{{ __('staff.notes.placeholder') }}" />
        <div class="staff-notes__send">
            @if ($both)
                <x-fields.button-group name="to" size="sm" required :value="$noteTo" aria-label="{{ __('staff.notes.to') }}"
                    :options="['item' => __('staff.notes.to_item'), 'player' => __('staff.notes.to_player')]" />
            @endif
            <x-button type="tertiary" size="small" submit>@t('staff.notes.add')</x-button>
        </div>
    </form>
</div>
@if ($oob ?? false)
    <span id="staff-notes-count" hx-swap-oob="true">{{ $total > 0 ? ' · ' . $total : '' }}</span>
@endif
