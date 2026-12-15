    <div class="popover notification-dropdown" data-notification-dropdown role="dialog"
        aria-label="{{ __('def.notifications') }}" aria-hidden="true" hx-boost="false">
        <div class="notification-dropdown__head" data-notification-content data-empty-text="@t('def.no_notifications')">
            <div class="notification-dropdown__top">
                <span class="notification-dropdown__title">@t('def.notifications')</span>
                <button type="button" class="notification-dropdown__text-btn" data-mark-all-read>@t('def.mark_all_read')</button>
                {{-- <details>, not a kit dropdown: the kit portals menus to <body>, and a click
                     outside [data-notification-dropdown] closes the panel before the action runs. --}}
                <details class="notification-dropdown__more">
                    <summary class="notification-dropdown__more-btn" aria-label="{{ __('def.more') }}" data-tooltip="{{ __('def.more') }}">
                        <x-icon path="sl.linear.menu-dots" aria-hidden="true" />
                    </summary>
                    <div class="notification-dropdown__more-menu">
                        @if(config('app.notifications_sound_enabled', true))
                            <button type="button" class="notification-dropdown__more-item" data-notification-sound-toggle
                                data-label-on="{{ __('def.notification_sound_on') }}"
                                data-label-off="{{ __('def.notification_sound_off') }}">
                                <span data-sound-icon-on>
                                    <x-icon path="sl.linear.volume-loud" aria-hidden="true" />
                                    @t('def.notification_sound_on')
                                </span>
                                <span data-sound-icon-off style="display:none">
                                    <x-icon path="sl.linear.volume-cross" aria-hidden="true" />
                                    @t('def.notification_sound_off')
                                </span>
                            </button>
                        @endif
                        <button type="button" class="notification-dropdown__more-item notification-dropdown__more-item--danger" data-clear-all>
                            <x-icon path="sl.linear.trash-bin-minimalistic" aria-hidden="true" />
                            @t('def.clear_all')
                        </button>
                    </div>
                </details>
            </div>

            {{-- Nothing unread: open on the full list rather than an empty one. --}}
            @php($unreadCount = notification()->countUnread())
            <x-tabs name="notifications" variant="secondary" :scrollable="false">
                <x-slot:headings>
                    <x-tab-heading name="notif-unread" :active="$unreadCount > 0" label="{{ __('def.inbox') }}"
                        badge="{{ $unreadCount }}" data-notification-count-unread />
                    <x-tab-heading name="notif-all" :active="$unreadCount === 0" label="{{ __('def.general') }}"
                        badge="{{ notification()->countAll() }}" data-notification-count-all />
                </x-slot:headings>

                <x-tab-body>
                    <x-tab-content name="notif-unread" :active="$unreadCount > 0"
                        class="notification-dropdown__list" data-notification-list="unread"
                        data-notification-src="{{ url('sidebar/notifications/unread') }}">
                        @include('flute::partials.notifications.skeleton')
                    </x-tab-content>

                    <x-tab-content name="notif-all" :active="$unreadCount === 0"
                        class="notification-dropdown__list" data-notification-list="all"
                        data-notification-src="{{ url('sidebar/notifications/all') }}">
                        @include('flute::partials.notifications.skeleton')
                    </x-tab-content>
                </x-tab-body>
            </x-tabs>
            <template data-notification-empty>@include('flute::partials.notifications.empty')</template>
        </div>
    </div>
