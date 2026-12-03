@php
    $roles = $row['roles'] ?? [];
    $balance = (string) ($row['balance'] ?? '');
@endphp
@if(count($roles) === 0 && $balance === '')
    <span class="player-cell-empty">—</span>
@else
    <div class="player-account-cell">
        @if(count($roles) > 0)
            <span class="player-roles">
                @foreach(array_slice($roles, 0, 2) as $role)
                    @php $color = \Flute\Admin\UI\Support\PickerSources::color($role['color']); @endphp
                    <span class="player-roles__pill" @if($color) style="--player-role-color: {{ $color }};" @endif>{{ $role['name'] }}</span>
                @endforeach
                @if(count($roles) > 2)
                    <span class="player-roles__more" data-tooltip="{{ implode(', ', array_column(array_slice($roles, 2), 'name')) }}">+{{ count($roles) - 2 }}</span>
                @endif
            </span>
        @endif
        @if($balance !== '')
            <span class="player-account-cell__balance">
                <x-icon path="sl.linear.wallet" />
                {{ $balance }}
            </span>
        @endif
    </div>
@endif
