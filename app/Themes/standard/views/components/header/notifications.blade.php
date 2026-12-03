{{-- Rendered here, not in the actions list: the Studio header block renders this component alone. --}}
<x-header.moderation />
<li class="navbar__notifications-wrapper">
    <button class="navbar__notifications" data-notification-toggle
        data-tooltip="{{ __('def.notifications') }}" aria-label="{{ __('def.notifications') }}"
        aria-expanded="false" aria-haspopup="dialog">
        <x-icon path="sl.linear.bell" aria-hidden="true" />

        {{-- Polled by runtime/notifications.js (api/notifications/has-unread), not htmx:
             one request feeds the dot, both badges and the new-notification path.
             data-newest-id is the baseline an arrival is measured against. --}}
        @php($newestUnreadId = notification()->getNewestUnreadId())
        @php($soundChoice = \Flute\Core\Database\Entities\UserNotificationSetting::soundAttributes((int) user()->id))
        <span class="navbar__notifications-dot {{ $newestUnreadId ? 'active' : '' }}" id="notification-dot"
            data-newest-id="{{ $newestUnreadId ?? 0 }}"
            data-popup-enabled="{{ config('app.notifications_popup_enabled', true) ? 'true' : 'false' }}"
            data-sound-enabled="{{ config('app.notifications_sound_enabled', true) ? 'true' : 'false' }}"
            data-sound="{{ $soundChoice['sound'] }}" data-mention-sound="{{ $soundChoice['mention_sound'] }}"
            data-open-label="{{ __('def.notification_open') }}"
            aria-hidden="true"></span>
    </button>

    @include('flute::components.header.notifications-panel')
</li>
