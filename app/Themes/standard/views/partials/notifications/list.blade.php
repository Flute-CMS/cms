@if ($notifications)
    @php
        $notificationGroups = is_array(current($notifications)) ? $notifications : ['' => $notifications];
    @endphp
    @foreach ($notificationGroups as $notificationsDate => $notificationItems)
        @if ($notificationsDate !== '')
            <p class="notifications__date">{{ $notificationsDate }}</p>
        @endif
        <ul class="notifications__items">
            @foreach ($notificationItems as $notification)
                @include('flute::partials.notifications.item', ['notification' => $notification])
            @endforeach
        </ul>
    @endforeach
    @if (!empty($moreUrl))
        {{-- The next page replaces this button: its rows, then its own button if more are left. --}}
        <button type="button" class="notifications__more" hx-get="{{ $moreUrl }}" hx-target="this" hx-swap="outerHTML"
            hx-disabled-elt="this">@t('def.notifications_more')</button>
    @endif
@elseif (empty($continued))
    @include('flute::partials.notifications.empty')
@endif
