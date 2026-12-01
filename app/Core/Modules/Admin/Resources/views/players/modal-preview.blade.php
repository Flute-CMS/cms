@php
    /** @var string $kind balance|role|ban */
    /** @var string $label */
@endphp
{{-- The after side is recomputed by players/player-detail.js; without JS it mirrors before. --}}
<div class="player-preview" data-player-preview="{{ $kind }}"
    @if($kind === 'balance') data-before="{{ $before }}" data-currency="{{ $currency }}" @endif
    data-forever="{{ __('admin-players.modal.term.forever') }}"
    data-days="{{ __('admin-players.modal.term.days', ['count' => '#']) }}"
    data-until="{{ __('admin-players.modal.until', ['date' => '#']) }}"
    data-banned="{{ __('admin-players.modal.ban.banned') }}">
    <span class="player-preview__label">{{ $label }}</span>
    <div class="player-preview__row">
        <span class="player-preview__side">
            @if($kind === 'balance')
                <span class="player-preview__value">{{ number_format((float) $before, 2, '.', ' ') }} {{ $currency }}</span>
            @elseif($kind === 'role')
                <span class="player-roles" data-preview-before>
                    @forelse($roles as $role)
                        <span class="player-roles__pill" @if($color = \Flute\Admin\UI\Support\PickerSources::color($role['color'])) style="--player-role-color: {{ $color }};" @endif>{{ $role['name'] }}</span>
                    @empty
                        <span class="player-preview__muted">{{ __('admin-players.no_roles') }}</span>
                    @endforelse
                </span>
            @else
                <span class="player-status player-status--success"><span class="flute-dot flute-dot--success"></span>{{ $before }}</span>
            @endif
        </span>
        <x-icon path="sl.linear.arrow-right" class="player-preview__arrow" />
        <span class="player-preview__side player-preview__side--after" data-preview-after>
            @if($kind === 'balance')
                <span class="player-preview__value">{{ number_format((float) $before, 2, '.', ' ') }} {{ $currency }}</span>
            @elseif($kind === 'role')
                <span class="player-preview__muted">{{ __('admin-players.modal.role.pick') }}</span>
            @else
                <span class="player-status player-status--danger"><span class="flute-dot flute-dot--danger"></span>{{ __('admin-players.modal.ban.banned') }}</span>
            @endif
        </span>
    </div>
</div>
