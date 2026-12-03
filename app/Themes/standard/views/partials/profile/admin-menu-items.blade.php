{{-- Groups by how often they are used; danger actions kept apart at the end. --}}
@if ($canTransfer ?? false)
    @include('flute::partials.wallet.transfer-menu-item', ['user' => $user])
@endif
@include('flute::partials.profile.folded-actions', ['user' => $user, 'divider' => $canTransfer ?? false, 'dangerApart' => true])

<div class="profile__admin-dropdown-divider"></div>
<p class="profile__admin-dropdown-label">@t('profile.admin_actions.group_account')</p>
<button type="button" class="profile__admin-dropdown-item" data-modal-open="profile-add-balance-modal">
    <x-icon path="sl.linear.add-circle" />
    <span>@t('profile.admin_actions.add_balance')</span>
    <span class="profile__admin-dropdown-aside">
        {{ number_format((float) ($user->balance ?? 0), 2) }} {{ config('lk.currency_view') }}
    </span>
</button>
<button type="button" class="profile__admin-dropdown-item" data-modal-open="profile-remove-balance-modal">
    <x-icon path="sl.linear.minus-circle" />
    <span>@t('profile.admin_actions.remove_balance')</span>
</button>
<button type="button" class="profile__admin-dropdown-item"
    hx-post="{{ url('api/profile/' . $user->id . '/toggle-verified') }}" hx-swap="none"
    data-success-reload="300">
    <x-icon path="{{ $user->verified ? 'sl.linear.danger-circle' : 'sl.linear.verified-check' }}" />
    <span>{{ $user->verified ? __('profile.admin_actions.unverify_user') : __('profile.admin_actions.verify_user') }}</span>
</button>
<button type="button" class="profile__admin-dropdown-item profile__admin-dropdown-item--warning"
    hx-post="{{ url('api/profile/' . $user->id . '/clear-sessions') }}" hx-trigger="confirmed" hx-swap="none"
    hx-flute-confirm="{{ __('profile.admin_actions.clear_sessions_confirm') }}" hx-flute-confirm-type="warning"
    data-success-reload="300">
    <x-icon path="sl.linear.logout-2" />
    <span>@t('profile.admin_actions.clear_sessions')</span>
</button>

<div class="profile__admin-dropdown-divider"></div>
<p class="profile__admin-dropdown-label">@t('profile.admin_actions.group_danger')</p>
@foreach ($foldedActions ?? [] as $action)
    @continue($action->variant !== 'danger')
    @include('flute::partials.profile.folded-action', ['action' => $action, 'user' => $user])
@endforeach
@if ($user->isBlocked())
    <button type="button" class="profile__admin-dropdown-item profile__admin-dropdown-item--success"
        hx-post="{{ url('api/profile/' . $user->id . '/unban') }}" hx-trigger="confirmed" hx-swap="none"
        hx-flute-confirm="{{ __('profile.admin_actions.unban_confirm') }}" hx-flute-confirm-type="success"
        data-success-reload="300">
        <x-icon path="sl.linear.lock-unlocked" />
        <span>@t('profile.admin_actions.unban_user')</span>
    </button>
@else
    <button type="button" class="profile__admin-dropdown-item profile__admin-dropdown-item--danger"
        data-modal-open="profile-ban-modal">
        <x-icon path="sl.linear.forbidden-circle" />
        <span>@t('profile.admin_actions.ban_user')</span>
    </button>
@endif
