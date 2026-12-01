@php
    $extraData = $notification->getExtraData();
    // Actor = the user the notification is about (replied, added you, invited you).
    $actor = is_array($extraData['actor'] ?? null) ? $extraData['actor'] : null;
    $iconIsImage = $notification->icon
        && (str_starts_with($notification->icon, 'http://') || str_starts_with($notification->icon, 'https://'));

    $btnTypes = [
        'primary' => 'primary',
        'success' => 'primary',
        'secondary' => 'secondary',
        'outline' => 'outline',
        'danger' => 'danger',
        'error' => 'danger',
    ];
@endphp
<li class="notification-item {{ $notification->viewed ? 'viewed' : 'unread' }} {{ $notification->url ? 'hovered' : '' }}"
    data-id="{{ $notification->id }}"
    @if ($notification->url && $notification->type !== 'button') data-url="{{ url($notification->url) }}" @endif>
    @if ($actor)
        <span class="notification-actor-avatar {{ !empty($actor['online']) ? 'is-online' : '' }}">
            <x-avatar src="{{ $actor['avatar'] ?? '' }}" :frame="$actor['frame'] ?? null"
                alt="{{ $actor['name'] ?? '' }}"
                fallback="{{ mb_substr((string) ($actor['name'] ?? '?'), 0, 1) }}" />
        </span>
    @else
        <div class="notification-icon {{ $iconIsImage ? 'notification-icon--round' : '' }}">
            @if ($iconIsImage)
                <img src="{{ url($notification->icon) }}" alt="{{ transValue($notification->title) }}" loading="lazy">
            @else
                <x-icon path="{{ $notification->icon ?? 'sl.linear.bell' }}" />
            @endif
        </div>
    @endif
    <div class="notification-content">
        <div class="notification-header">
            <div class="notification-heading">
                <h6 class="notification-title {{ $actor ? 'notification-title--sentence' : '' }}">@if ($actor)<span class="notification-actor">{{ $actor['name'] }}</span> @endif{{ transValue($notification->title) }}</h6>
                <small class="notification-date">{{ carbon($notification->createdAt)->diffForHumans() }}</small>
            </div>
            <div class="notification-meta">
                @if (!$notification->viewed)
                    <span class="notification-unread-indicator"></span>
                @endif
                <x-button type="ghost" size="small" iconOnly
                    data-notification-delete="{{ $notification->id }}"
                    data-tooltip="{{ __('def.delete') }}" aria-label="{{ __('def.delete') }}">
                    <x-icon path="sl.linear.trash-bin-minimalistic" />
                </x-button>
            </div>
        </div>

        @if (!empty($notification->content))
            <div class="notification-text">{!! markdown()->parse(transValue($notification->content)) !!}</div>
        @endif

        @if ($notification->type === 'button' && !empty($extraData['buttons']))
            <div class="notification-buttons">
                @foreach ($extraData['buttons'] as $button)
                    @php
                        $btnStyle = $button['style'] ?? $button['type'] ?? 'primary';
                        $btnType = $btnTypes[$btnStyle] ?? 'primary';
                        $btnAction = $button['action'] ?? 'navigate';
                        $btnLabel = __($button['label'] ?? $button['text'] ?? '');
                        $rawUrl = trim((string) ($button['url'] ?? ''));
                        $hasUrl = $rawUrl !== '' && $rawUrl !== '#';
                        $btnUrl = $hasUrl ? url($rawUrl) : '#';
                        $btnMethod = strtolower($button['method'] ?? 'post');
                        $btnMethod = in_array($btnMethod, ['post', 'put', 'delete'], true) ? $btnMethod : 'post';
                        $btnTarget = ($button['target'] ?? '_self') === '_blank' ? '_blank' : '_self';
                    @endphp
                    @continue(in_array($btnAction, ['navigate', 'api'], true) && !$hasUrl)
                    @if ($btnAction === 'api')
                        {{-- Native button + kit classes: the hx-METHOD attribute name is dynamic,
                             and Blade cannot interpolate an attribute name inside an <x-*> tag. --}}
                        <button type="button" class="button button--{{ $btnType }} button--sm"
                            hx-{{ $btnMethod }}="{{ $btnUrl }}" hx-swap="none"
                            data-success-event="notification:dismiss">
                            {{ $btnLabel }}
                        </button>
                    @elseif ($btnAction === 'dismiss')
                        <x-button type="{{ $btnType }}" size="small" data-notification-dismiss>
                            {{ $btnLabel }}
                        </x-button>
                    @else
                        <x-button type="{{ $btnType }}" size="small" href="{{ $btnUrl }}"
                            target="{{ $btnTarget }}" rel="{{ $btnTarget === '_blank' ? 'noopener' : '' }}">
                            {{ $btnLabel }}
                        </x-button>
                    @endif
                @endforeach
            </div>
        @elseif ($notification->type === 'file' && !empty($notification->url))
            <div class="notification-buttons">
                <x-button type="outline" size="small" href="{{ url($notification->url) }}" target="_blank" rel="noopener">
                    <x-icon path="sl.linear.link" />
                    {{ basename(parse_url($notification->url, PHP_URL_PATH) ?: '') ?: __('def.download_file') }}
                </x-button>
            </div>
        @endif
    </div>
</li>
