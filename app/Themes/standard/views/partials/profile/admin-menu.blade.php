{{-- Moderator's dialogs for someone else's profile; the «…» items come lazily (`actions-menu`). --}}
<x-modal id="profile-add-balance-modal" :title="__('profile.admin_actions.add_balance')"
    :loadUrl="url('api/profile/' . $user->id . '/modal/add-balance')" size="small" :boosted="true" />
<x-modal id="profile-remove-balance-modal" :title="__('profile.admin_actions.remove_balance')"
    :loadUrl="url('api/profile/' . $user->id . '/modal/remove-balance')" size="small" :boosted="true" />
<x-modal id="profile-ban-modal" :title="__('profile.admin_actions.ban_user')"
    :loadUrl="url('api/profile/' . $user->id . '/modal/ban')" size="small" :boosted="true" />
