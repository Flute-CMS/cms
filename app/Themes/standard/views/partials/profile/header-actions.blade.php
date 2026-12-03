{{-- Quiet actions row; the «…» items are asked on hover or focus (`actions-menu`). --}}
@php
    $profileUrl = (string) url('profile/' . $user->getUrl());
@endphp

<div class="profile-card__actions">
    @if ($isSelf && !$user->isTemporary())
        <x-button type="tertiary" size="small" class="profile-card__main-action" data-modal-open="profile-editor-modal">
            <x-icon path="sl.linear.pen" aria-hidden="true" />
            @t('profile.edit.shell.edit_profile')
        </x-button>
    @elseif ($canManage)
        <x-button type="tertiary" size="small" class="profile-card__main-action" :href="url('admin/players/user/' . $user->id)">
            <x-icon path="sl.linear.pen" aria-hidden="true" />
            @t('profile.overview.admin.open_in_admin')
        </x-button>
    @endif

    @php
        $canTransfer = !$isSelf && user()->isLoggedIn() && !$user->isTemporary()
            && \Flute\Core\Modules\Payments\Services\BalanceTransferService::enabled();
        $adminMenu = $canManage && !$user->isTemporary();
        $menuId = 'profile-user-dropdown-' . $user->id;
    @endphp

    @if ($isSelf)
        <x-button type="tertiary" size="small" iconOnly data-modal-open="user-settings-modal"
            :data-tooltip="__('def.settings')" :aria-label="__('def.settings')">
            <x-icon path="sl.linear.settings" aria-hidden="true" />
        </x-button>
    @endif

    @stack('profile_actions')
    @if (isset($sections['profile_actions']))
        {!! $sections['profile_actions'] !!}
    @endif

    <div class="profile__admin-menu">
        <x-button type="tertiary" size="small" iconOnly data-dropdown-open="{{ $menuId }}" id="{{ $menuId }}-open"
            :data-tooltip="__('def.actions')" :aria-label="__('def.actions')">
            <x-icon path="sl.linear.menu-dots" aria-hidden="true" />
        </x-button>
        <div class="profile__admin-dropdown" data-dropdown="{{ $menuId }}" data-no-prefetch
            hx-get="{{ url('profile/' . $user->getUrl())->addParams(['menu' => 'actions']) }}"
            hx-trigger="pointerenter once from:#{{ $menuId }}-open, focusin once from:#{{ $menuId }}-open"
            hx-swap="innerHTML" hx-push-url="false">
            <button type="button" class="profile__admin-dropdown-item" role="menuitem" data-copy="{{ $profileUrl }}">
                <x-icon path="sl.linear.link" aria-hidden="true" />
                <span>@t('profile.overview.copy_link')</span>
            </button>
            <x-skeleton width="80%" height="1rem" class="profile__admin-dropdown-skeleton" />
        </div>
    </div>
    @includeWhen($adminMenu, 'flute::partials.profile.admin-menu', ['user' => $user])

    @if ($canTransfer)
        <x-modal id="wallet-transfer-modal-{{ $user->id }}" :title="__('wallet.transfer.title')" size="small"
            :loadUrl="url('wallet/transfer?to=' . $user->id)" :boosted="true" />
    @endif
</div>
