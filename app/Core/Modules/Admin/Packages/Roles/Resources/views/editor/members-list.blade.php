@php
    /** @var \Flute\Core\Database\Entities\Role $role */
    /** @var array{rows: array, total: int, canAssign: bool} $members */
@endphp
<div id="role-members" class="flute-role-members">
    @if($members['rows'] === [])
        <div class="flute-empty-state flute-empty-state--inline">
            <x-icon path="sl.linear.users-group-rounded" class="flute-empty-state__icon" />
            <p class="flute-empty-state__title">{{ __('admin-roles.members.empty') }}</p>
        </div>
    @else
        <ul class="flute-role-members__list">
            @foreach($members['rows'] as $row)
                <li class="flute-role-members__row">
                    @if($row['avatar'] !== '')
                        <img class="flute-role-members__avatar" src="{{ url($row['avatar']) }}" alt="" loading="lazy">
                    @else
                        <span class="flute-role-members__avatar" aria-hidden="true">{{ mb_substr($row['name'], 0, 1) }}</span>
                    @endif
                    <a class="flute-role-members__name" href="{{ url(route('admin.players.user', ['user' => $row['id']])) }}">
                        {{ $row['name'] }}
                        @if($row['login'] !== '')<small>{{ $row['login'] }}</small>@endif
                    </a>
                    <span class="flute-role-members__term">
                        {{ $row['until'] !== null ? __('admin-users.roles.until', ['date' => $row['until']]) : __('admin-users.roles.permanent') }}
                    </span>
                    @if($members['canAssign'])
                        <button
                            type="button"
                            class="flute-ui-button flute-ui-button--ghost flute-ui-button--small flute-role-members__remove"
                            data-flute-action="removeRoleMember"
                            data-action-params='@json(['id' => $role->id, 'user' => $row['id']])'
                            data-confirm="{{ __('admin-roles.members.remove_confirm', ['name' => $row['name']]) }}"
                            aria-label="{{ __('admin-roles.members.remove') }} {{ $row['name'] }}"
                        >
                            {{ __('admin-roles.members.remove') }}
                        </button>
                    @endif
                </li>
            @endforeach
        </ul>
        @if($members['total'] > count($members['rows']))
            <p class="flute-role-members__more">
                {{ __('admin-roles.members.more', ['count' => $members['total'] - count($members['rows'])]) }}
                <a href="{{ url('/admin/players') . '?' . http_build_query(['players-table_filters' => ['role' => $role->id]]) }}">{{ __('admin-roles.members.open_players') }}</a>
            </p>
        @endif
    @endif
</div>
