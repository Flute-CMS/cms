{{-- Bell feed body. Rendered server-side so notification icons keep using the
     sprite component; the shell only swaps this fragment in. --}}
<div class="flute-shell__notifs-body" data-notif-count="{{ $unread }}">
    @forelse ($notifications as $notification)
        <div class="flute-shell__notif {{ $notification->viewed ? '' : 'is-unread' }}" data-notif-id="{{ $notification->id }}">
            <span class="flute-shell__notif-icon">
                <x-icon path="{{ $notification->icon ?: 'sl.linear.bell' }}" />
            </span>
            <div class="flute-shell__notif-main">
                @if ($notification->url)
                    <a class="flute-shell__notif-link" href="{{ url($notification->url) }}">{{ $notification->text('title') }}</a>
                @else
                    <span class="flute-shell__notif-title">{{ $notification->text('title') }}</span>
                @endif
                @if (!empty($notification->content))
                    <span class="flute-shell__notif-text">{{ mb_strimwidth(strip_tags($notification->text('content')), 0, 160, '…') }}</span>
                @endif
                <span class="flute-shell__notif-ago">{{ carbon($notification->createdAt)->diffForHumans() }}</span>
            </div>
            <button
                type="button"
                class="flute-shell__notif-del"
                data-notif-del="{{ $notification->id }}"
                aria-label="{{ __('def.delete') }}"
            >
                <x-icon path="sl.linear.close-circle" />
            </button>
        </div>
    @empty
        <div class="flute-shell__notifs-empty">
            <x-icon path="sl.linear.check-circle" />
            <span>{{ __('admin.shell.notifications.empty') }}</span>
        </div>
    @endforelse
</div>
