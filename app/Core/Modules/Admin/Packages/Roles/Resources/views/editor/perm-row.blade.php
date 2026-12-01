@php
    /** @var array<string,mixed> $entry */
    // Manage implies View; the JS locks View while Manage is on.
    $isTier = $entry['type'] === 'tier';
    $switches = $isTier
        ? [
            ['value' => $entry['view'], 'on' => $entry['read'], 'can' => $entry['canRead'], 'label' => 'admin-roles.editor.tier.read', 'implies' => [], 'presets' => $entry['presetRead'], 'forced' => $entry['write']],
            ['value' => $entry['name'], 'on' => $entry['write'], 'can' => $entry['canWrite'], 'label' => 'admin-roles.editor.tier.write', 'implies' => array_merge([$entry['view']], $entry['implies']), 'presets' => $entry['presetWrite']],
        ]
        : [
            ['value' => $entry['name'], 'on' => $entry['granted'], 'can' => $entry['canGrant'], 'label' => null, 'implies' => $entry['implies'], 'presets' => $entry['presets']],
        ];
    $locked = !array_filter($switches, static fn(array $s): bool => $s['can']);
@endphp
<div
    class="flute-perm {{ $locked ? 'is-locked' : '' }}"
    data-perm-row
    data-perm-search="{{ mb_strtolower($entry['label'] . ' ' . $entry['desc'] . ' ' . $entry['name']) }}"
>
    <span class="flute-perm__text">
        <span class="flute-perm__name">
            {{ $entry['label'] }}
            @if(!empty($entry['sensitive']))
                <span class="flute-perm__flag" data-tooltip="{{ __('admin-roles.editor.sensitive_hint') }}">
                    <x-icon path="sl.linear.danger-triangle" />{{ __('admin-roles.editor.sensitive') }}
                </span>
            @endif
            @if($locked)
                <x-icon path="sl.linear.lock-keyhole-minimalistic" class="flute-perm__lock" data-tooltip="{{ __('admin-roles.editor.locked_hint') }}" />
            @endif
        </span>
        @if($entry['desc'] !== '')
            <span class="flute-perm__desc">{{ $entry['desc'] }}</span>
        @endif
        <span class="flute-perm__implied" data-perm-implied hidden></span>
    </span>

    <span class="flute-perm__controls">
        @foreach($switches as $sw)
            <label class="flute-perm__control" @if(!$sw['can']) data-tooltip="{{ __('admin-roles.editor.locked_hint') }}" @endif>
                @if($sw['label'])
                    <span class="flute-perm__control-label">{{ __($sw['label']) }}</span>
                @endif
                <span class="flute-field flute-field--switch flute-perm__switch">
                    <span class="flute-field__switch">
                        <input
                            class="flute-field__control flute-field__control--switch"
                            type="checkbox"
                            name="permissions[]"
                            value="{{ $sw['value'] }}"
                            data-perm="{{ $sw['value'] }}"
                            data-perm-label="{{ $entry['label'] }}{{ $sw['label'] ? ' · ' . __($sw['label']) : '' }}"
                            data-implies="{{ implode(' ', $sw['implies']) }}"
                            data-presets="{{ implode(' ', $sw['presets']) }}"
                            aria-label="{{ $entry['label'] }}{{ $sw['label'] ? ' — ' . __($sw['label']) : '' }}"
                            @checked($sw['on'])
                            {{-- Implied on first paint too, so the dirty guard's baseline matches. --}}
                            @disabled(!$sw['can'] || !empty($sw['forced']))
                            @if(!$sw['can']) data-locked @endif
                            @if(!empty($sw['forced'])) data-forced @endif
                        >
                    </span>
                </span>
            </label>
        @endforeach
    </span>
</div>
