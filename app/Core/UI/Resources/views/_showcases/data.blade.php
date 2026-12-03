@php
    $now = time();
    $row = static fn(string $label): string => '<div class="cmp-states__row"><span class="cmp-states__label">' . e($label) . '</span><div class="cmp-states__stage" style="display:block">';
    $end = '</div></div>';
    $players = [['field' => 'player', 'label' => 'Player'], ['field' => 'reason', 'label' => 'Reason'], ['field' => 'term', 'label' => 'Term'], ['field' => 'status', 'label' => 'Status']];
    $bans = [
        ['player' => 'Nightjar', 'reason' => 'Rule 3.2 — cheating', 'term' => '7 days', 'status' => 'Active'],
        ['player' => 'Kestrel_with_a_very_long_nickname', 'reason' => 'Rule 1.4 — insulting other players in voice chat', 'term' => 'Forever', 'status' => 'Lifted'],
    ];
@endphp
@switch($alias)

@case('duration-field')
    @if($mode === 'preview')
        <x-duration-field name="preview_term" :value="604800" :presets="[3600, 86400, 604800]" />
    @else
        {!! $row('Presets and "forever"') !!}<x-duration-field name="term_a" label="Term" :value="604800" :presets="[3600, 86400, 604800, 2592000]" forever />{!! $end !!}
        {!! $row('Limit: presets and units above it are not offered') !!}<x-duration-field name="term_b" label="Term" :value="86400" :presets="[3600, 86400, 604800, 2592000]" :max="604800" />{!! $end !!}
        {!! $row('Forever selected') !!}<x-duration-field name="term_c" label="Term" :value="0" :presets="[86400, 604800]" forever />{!! $end !!}
        {!! $row('Empty, required') !!}<x-duration-field name="term_d" label="Term" required />{!! $end !!}
        {!! $row('Server error') !!}<x-duration-field name="term_e" label="Term" :value="1209600" :max="604800" error="The term is longer than your role allows." />{!! $end !!}
        {!! $row('Disabled') !!}<x-duration-field name="term_f" label="Term" :value="10800" disabled />{!! $end !!}
    @endif
    @break

@case('timeline')
    @if($mode === 'preview')
        <x-timeline style="width:100%"><x-timeline.item actor="Kestrel" :at="$now - 7200">banned the player for 7 days</x-timeline.item><x-timeline.item actor="Osprey" :at="$now - 600">cut the term to 3 days</x-timeline.item></x-timeline>
    @else
        {!! $row('Who · what · when') !!}<x-timeline><x-timeline.item actor="Kestrel" :at="$now - 3 * 86400">banned the player for 7 days</x-timeline.item><x-timeline.item actor="Osprey" :at="$now - 86400">cut the term to 3 days</x-timeline.item><x-timeline.item :at="$now - 120">The term expired</x-timeline.item></x-timeline>{!! $end !!}
        {!! $row('With a note and a long phrase') !!}<x-timeline><x-timeline.item actor="Osprey" :at="$now - 5400">lifted the punishment issued on the server Public #1 · Mirage after the appeal was reviewed by two moderators<x-slot:note>Wrong player: the demo shows another SteamID.</x-slot:note></x-timeline.item><x-timeline.item actor="Kestrel" :at="$now - 400 * 86400">issued a warning</x-timeline.item></x-timeline>{!! $end !!}
        {!! $row('Without time') !!}<x-timeline><x-timeline.item actor="System">imported the record</x-timeline.item></x-timeline>{!! $end !!}
    @endif
    @break

@case('facts')
    @if($mode === 'preview')
        <x-facts style="width:100%" :items="['Player' => 'Nightjar', 'Server' => 'Public #1', 'Issued by' => 'Kestrel']" />
    @else
        {!! $row('One column') !!}<x-facts :items="['Player' => 'Nightjar', 'Scope' => 'All servers', 'Issued by' => 'Kestrel', 'Source' => 'Game']" />{!! $end !!}
        {!! $row('Two columns (one on a phone)') !!}<x-facts columns="2" :items="['Player' => 'Nightjar', 'Scope' => 'All servers', 'Issued by' => 'Kestrel', 'Source' => 'Game']" />{!! $end !!}
        {!! $row('Markup values') !!}<x-facts><x-facts.item label="SteamID"><x-copy-value value="STEAM_0:1:52245092" /></x-facts.item><x-facts.item label="Issued"><x-relative-time :at="$now - 3 * 86400" /></x-facts.item><x-facts.item label="Status"><x-chip type="danger" soft>Active</x-chip></x-facts.item><x-facts.item label="Reason">Rule 1.4 — insulting other players in voice chat, repeated after two warnings from different moderators</x-facts.item></x-facts>{!! $end !!}
    @endif
    @break

@case('relative-time')
    @if($mode === 'preview')
        <x-relative-time :at="$now - 3 * 3600" />
    @else
        {!! $row('Past') !!}<x-relative-time :at="$now - 20" /> · <x-relative-time :at="$now - 3 * 3600" /> · <x-relative-time :at="$now - 3 * 86400" /> · <x-relative-time :at="$now - 400 * 86400" />{!! $end !!}
        {!! $row('Future') !!}<x-relative-time :at="$now + 2 * 86400" /> · <x-relative-time :at="$now + 90 * 86400" />{!! $end !!}
        {!! $row('Remaining') !!}<x-relative-time mode="remaining" :at="$now + 2 * 86400 + 4 * 3600" /> · <x-relative-time mode="remaining" :at="$now + 3 * 3600 + 1200" /> · <x-relative-time mode="remaining" :at="$now + 300" /> · <x-relative-time mode="remaining" :at="$now - 60" />{!! $end !!}
    @endif
    @break

@case('copy-value')
    @if($mode === 'preview')
        <x-copy-value value="STEAM_0:1:52245092" />
    @else
        {!! $row('Value') !!}<x-copy-value value="STEAM_0:1:52245092" />{!! $end !!}
        {!! $row('Shown text differs from the copied value') !!}<x-copy-value value="connect 10.0.4.12:27015">10.0.4.12:27015</x-copy-value>{!! $end !!}
        {!! $row('Muted, inside text') !!}<span style="color:var(--muted)">SteamID64 <x-copy-value value="76561198064755913" /></span>{!! $end !!}
    @endif
    @break

@case('applied-filters')
    @if($mode === 'preview')
        <x-applied-filters base="#" :query="['server' => 2]" :filters="[['label' => 'Server', 'value' => 'Public #1', 'param' => 'server']]" />
    @else
        {!! $row('Several filters') !!}<x-applied-filters base="/_dev/ui-kit/c/applied-filters" :query="['q' => 'nightjar', 'server' => 2, 'status' => 'active', 'page' => 3]" :filters="[['label' => 'Search', 'value' => 'nightjar', 'param' => 'q'], ['label' => 'Server', 'value' => 'Public #1 · Mirage', 'param' => 'server'], ['label' => 'Status', 'value' => 'Active', 'param' => 'status']]" />{!! $end !!}
        {!! $row('One filter, long value') !!}<x-applied-filters base="/_dev/ui-kit/c/applied-filters" :query="['q' => 'x']" :filters="[['label' => 'Search', 'value' => 'a very long search phrase that someone pasted into the field by mistake', 'param' => 'q']]" />{!! $end !!}
        {!! $row('No filters: nothing is rendered') !!}<x-applied-filters :filters="[]" /><span class="cmp-states__na">—</span>{!! $end !!}
    @endif
    @break

@case('meter')
    @if($mode === 'preview')
        <x-meter :value="62" size="sm" variant="danger" style="width:100%" />
    @else
        {!! $row('Remaining term: phrase + thin meter') !!}<div style="display:grid;gap:6px;max-width:260px"><span>7 days · <x-relative-time mode="remaining" :at="$now + 2 * 86400 + 4 * 3600" /></span><x-meter size="sm" variant="danger" :value="2 * 86400 + 4 * 3600" :max="7 * 86400" value-text="2 d 4 h left" /></div>{!! $end !!}
        {!! $row('Variants, default size') !!}<div style="display:grid;gap:10px;max-width:260px"><x-meter :value="80" variant="success" /><x-meter :value="45" variant="warning" /><x-meter :value="12" variant="danger" label="Storage" show-value /></div>{!! $end !!}
    @endif
    @break

@case('table-stack')
    @if($mode === 'preview')
        <x-table stack :columns="$players" :rows="array_slice($bans, 0, 1)" style="width:100%" />
    @else
        {!! $row('stack: rows fold into "label — value" blocks under 40rem') !!}<x-table stack variant="secondary" :columns="$players" :rows="$bans" />{!! $end !!}
        {!! $row('Own markup: data-label on each cell') !!}<x-table stack><x-slot:head><thead class="table__header"><tr><th class="table__column">Role</th><th class="table__column">Term limit</th><th class="table__column">Per day</th></tr></thead></x-slot:head><tbody class="table__body"><tr class="table__row"><td class="table__cell" data-label="Role">Moderator</td><td class="table__cell" data-label="Term limit">7 days</td><td class="table__cell" data-label="Per day">20</td></tr><tr class="table__row"><td class="table__cell" data-label="Role">Senior moderator</td><td class="table__cell" data-label="Term limit">No limit</td><td class="table__cell" data-label="Per day">No limit</td></tr></tbody></x-table>{!! $end !!}
    @endif
    @break

@endswitch
