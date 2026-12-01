{{-- The response to session actions is this partial again, swapped in place by htmx. --}}
<div class="profile-devices" hx-target="this" hx-swap="outerHTML">
    @if (!sizeof($devices) && !sizeof($tokens))
        <div class="profile-empty">
            <x-icon path="sl.linear.devices" aria-hidden="true" />
            <span>@t('profile.overview.devices_section.empty')</span>
        </div>
    @else
        <ul class="profile-list">
            @foreach ($devices as $device)
                @php($seen = $device['lastUsedAt'] ?? $device['createdAt'])
                <li class="profile-list__row">
                    <span class="profile-list__logo profile-list__logo--icon">
                        <x-icon path="{{ $device['mobile'] ? 'sl.linear.smartphone' : 'sl.linear.monitor' }}" aria-hidden="true" />
                    </span>
                    <span class="profile-list__main">
                        <span class="profile-list__title" data-tooltip="{{ $device['raw'] }}">
                            {{ $device['title'] }}
                            @if ($device['current'])
                                <span class="profile-chip profile-chip--success">@t('profile.overview.devices_section.current')</span>
                            @endif
                        </span>
                        <span class="profile-list__meta">
                            <span>{{ $device['ip'] }}</span>
                            @if ($device['createdAt'])
                                <span>{{ __('profile.overview.devices_section.signed_in', [':when' => carbon($device['createdAt'])->format('d.m.Y H:i')]) }}</span>
                            @endif
                            @if ($seen)
                                <time datetime="{{ carbon($seen)->toISOString() }}" data-tooltip="{{ carbon($seen)->format('d.m.Y H:i') }}">{{ __('profile.overview.devices_section.active', [':when' => carbon($seen)->diffForHumans()]) }}</time>
                            @endif
                        </span>
                    </span>
                    @if ($isOwner && !$device['current'])
                        <span class="profile-list__side">
                            <button type="button" class="profile-list__action"
                                hx-post="{{ url('profile/sessions/' . $device['id'] . '/end') }}" hx-trigger="confirmed"
                                hx-flute-confirm="{{ __('profile.overview.devices_section.confirm_end') }}"
                                hx-flute-confirm-type="warning">
                                @t('profile.overview.devices_section.end')
                            </button>
                        </span>
                    @endif
                </li>
            @endforeach
        </ul>
        @if ($more > 0)
            <p class="profile-list__summary">{{ __('profile.overview.devices_section.more', [':count' => $more]) }}</p>
        @endif

        @if (sizeof($tokens))
            <div class="profile-list__summary">@t('profile.overview.devices_section.tokens_title')</div>
            <ul class="profile-list">
                @foreach ($tokens as $token)
                    <li class="profile-list__row">
                        <span class="profile-list__logo profile-list__logo--icon">
                            <x-icon path="{{ $token['client_id'] !== null ? 'sl.linear.plug-circle' : 'sl.linear.key' }}" aria-hidden="true" />
                        </span>
                        <span class="profile-list__main">
                            <span class="profile-list__title">
                                {{ $token['name'] }}
                                @if ($token['client_id'] !== null)
                                    <span class="profile-chip">@t('profile.overview.devices_section.token_app')</span>
                                @endif
                            </span>
                            <span class="profile-list__meta">
                                <span>{{ __('profile.overview.devices_section.token_created', [':when' => carbon($token['created_at'])->format('d.m.Y H:i')]) }}</span>
                                @if ($token['last_used_at'])
                                    <time datetime="{{ $token['last_used_at'] }}" data-tooltip="{{ carbon($token['last_used_at'])->format('d.m.Y H:i') }}">{{ __('profile.overview.devices_section.active', [':when' => carbon($token['last_used_at'])->diffForHumans()]) }}</time>
                                @else
                                    <span>@t('profile.overview.devices_section.token_unused')</span>
                                @endif
                            </span>
                        </span>
                        @if ($isOwner)
                            <span class="profile-list__side">
                                <button type="button" class="profile-list__action"
                                    hx-post="{{ url('profile/tokens/' . $token['id'] . '/revoke') }}" hx-trigger="confirmed"
                                    hx-flute-confirm="{{ __('profile.overview.devices_section.confirm_revoke', [':name' => $token['name']]) }}"
                                    hx-flute-confirm-type="warning">
                                    @t('profile.overview.devices_section.revoke')
                                </button>
                            </span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($isOwner && (sizeof($tokens) || collect($devices)->contains(fn($d) => !$d['current'])))
            <div class="profile-list__footer">
                <button type="button" class="profile-list__action profile-list__action--danger"
                    hx-post="{{ url('profile/sessions/end-others') }}" hx-trigger="confirmed"
                    hx-flute-confirm="{{ __('profile.overview.devices_section.confirm_end_others') }}"
                    hx-flute-confirm-type="error">
                    <x-icon path="sl.linear.logout-2" aria-hidden="true" />
                    @t('profile.overview.devices_section.end_others')
                </button>
            </div>
        @endif
    @endif
</div>
