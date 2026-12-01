@php
    /** @var array<string,mixed> $data */
    $authed = (bool) ($data['authenticated'] ?? false);
    $roles = (array) ($data['roles'] ?? []);
    $perms = (array) ($data['permissions'] ?? []);
@endphp
<h2>Security</h2>

<div class="metrics">
    <div class="metric-group">
        <div class="metric">
            <span class="value status-{{ $authed ? 'success' : 'warning' }}">{{ $authed ? 'Yes' : 'No' }}</span>
            <span class="label">Authenticated</span>
        </div>
        <div class="metric">
            <span class="value value--text">{{ $authed ? ($data['name'] ?: ('#' . ($data['user_id'] ?? 0))) : 'guest' }}</span>
            <span class="label">User</span>
        </div>
        <div class="metric">
            <span class="value">{{ count($roles) }}</span>
            <span class="label">Roles</span>
        </div>
        <div class="metric">
            <span class="value">{{ (int) ($data['permission_count'] ?? 0) }}</span>
            <span class="label">Permissions</span>
        </div>
    </div>
</div>

@if($authed)
    @include('profiler::panels._table', ['title' => 'User', 'rows' => array_filter([
        'ID' => (string) ($data['user_id'] ?? ''),
        'Name' => $data['name'] ?? '',
        'Login' => $data['login'] ?? '',
        'Email' => $data['email'] ?? '',
        'Primary role' => $data['primary_role'] ?? '',
        'Highest priority' => (string) ($data['highest_priority'] ?? 0),
        'User class' => $data['user_class'] ?? '',
    ], static fn ($v) => $v !== '')])

    <h3>Roles</h3>
    @if(empty($roles))
        <div class="empty"><p>No roles</p></div>
    @else
        <table>
            <thead><tr><th style="width:220px;">Role</th><th>Priority</th></tr></thead>
            <tbody>
            @foreach($roles as $role)
                <tr>
                    <th>
                        @if(!empty($role['color']))
                            <span class="role-dot" style="background:{{ $role['color'] }};"></span>
                        @endif
                        {{ $role['name'] }}
                        @if(!empty($role['primary']))<span class="label status-success">primary</span>@endif
                    </th>
                    <td><span class="font-normal">{{ (int) ($role['priority'] ?? 0) }}</span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif

    @include('profiler::panels._table', ['title' => 'Permissions', 'empty' => 'No permissions', 'rows' => $perms])
@else
    <div class="empty empty-panel"><p>No authenticated user — this request was made as a guest.</p></div>
@endif

@include('profiler::panels._table', ['title' => 'Guard / Token', 'rows' => array_filter([
    'Guard' => $data['guard'] ?? '',
    'Authenticator' => $data['authenticator'] ?? '',
    'Auth token' => !empty($data['token_present']) ? 'present (masked)' : 'none',
    'Session user_id' => ($data['session_user_id'] ?? null) !== null ? (string) $data['session_user_id'] : 'n/a',
], static fn ($v) => $v !== '')])
