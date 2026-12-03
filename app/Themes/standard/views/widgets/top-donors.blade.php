@php
    $mode = $settings['display_mode'] ?? 'podium';
    $showAmount = $settings['show_amount'] ?? true;
    $currency = config('lk.currency_view');
@endphp

<x-card class="widget widget--top-donors widget--top-donors-{{ $mode }}">
    <x-slot name="header">
        <h5 class="widget__title">
            <span class="widget__title-icon"><x-icon path="sl.linear.hand-heart" /></span>
            {{ __('widgets.top_donors') }}
        </h5>
    </x-slot>

    @if (!empty($users))
        <div hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true">

            @if ($mode === 'podium')
                @php
                    $podium = array_slice($users, 0, 3);
                    $rest = array_slice($users, 3);
                    $podiumOrder = [];
                    if (isset($podium[1])) $podiumOrder[] = ['data' => $podium[1], 'place' => 2];
                    if (isset($podium[0])) $podiumOrder[] = ['data' => $podium[0], 'place' => 1];
                    if (isset($podium[2])) $podiumOrder[] = ['data' => $podium[2], 'place' => 3];
                @endphp

                @if ($podiumOrder)
                    <div class="widget__podium">
                        @foreach ($podiumOrder as $item)
                            @php $user = $item['data']['user']; $donated = $item['data']['donated']; $place = $item['place']; @endphp
                            <a href="{{ url('profile/' . $user->getUrl()) }}" data-user-card
                                class="widget__podium-item widget__podium-item--{{ $place }}">
                                <span class="widget__podium-avatar">
                                    <x-avatar :src="$user->getAvatarUrl()" :frame="$user->getAvatarFrame()" alt="{{ $user->name }}" />
                                    <span class="widget__podium-badge">{{ $place }}</span>
                                </span>
                                <span class="widget__podium-name">{!! $user->getDisplayName() !!}</span>
                                @if ($showAmount)
                                    <span class="widget__podium-amount">{{ number_format($donated, 0, '', ' ') }} {{ $currency }}</span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                @endif

                @if ($rest)
                    <div class="widget__list">
                        @foreach ($rest as $index => $item)
                            @php $user = $item['user']; $donated = $item['donated']; @endphp
                            <a href="{{ url('profile/' . $user->getUrl()) }}" data-user-card class="widget__row">
                                <span class="widget__row-rank">{{ $index + 4 }}</span>
                                <x-avatar :src="$user->getAvatarUrl()" :frame="$user->getAvatarFrame()" alt="{{ $user->name }}" size="sm" />
                                <div class="widget__row-body">
                                    <span class="widget__row-title">{!! $user->getDisplayName() !!}</span>
                                </div>
                                @if ($showAmount)
                                    <span class="widget__row-meta">{{ number_format($donated, 0, '', ' ') }} {{ $currency }}</span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                @endif

            @elseif ($mode === 'list')
                <div class="widget__list">
                    @foreach ($users as $index => $item)
                        @php $user = $item['user']; $donated = $item['donated']; $position = $index + 1; @endphp
                        <a href="{{ url('profile/' . $user->getUrl()) }}" data-user-card
                            class="widget__row {{ $position <= 3 ? 'widget__row--medal-' . $position : '' }}">
                            <span class="widget__row-rank">{{ $position }}</span>
                            <x-avatar :src="$user->getAvatarUrl()" :frame="$user->getAvatarFrame()" alt="{{ $user->name }}" size="sm" />
                            <div class="widget__row-body">
                                <span class="widget__row-title">{!! $user->getDisplayName() !!}</span>
                            </div>
                            @if ($showAmount)
                                <span class="widget__row-meta">{{ number_format($donated, 0, '', ' ') }} {{ $currency }}</span>
                            @endif
                        </a>
                    @endforeach
                </div>

            @elseif ($mode === 'compact')
                <div class="widget__avatars widget__avatars--stack">
                    @foreach ($users as $index => $item)
                        @php $user = $item['user']; $donated = $item['donated']; $position = $index + 1; @endphp
                        <a href="{{ url('profile/' . $user->getUrl()) }}" data-user-card
                            class="widget__compact-item {{ $position <= 3 ? 'widget__compact-item--' . $position : '' }}"
                            data-tooltip="{{ $user->name }}{{ $showAmount ? ' — ' . number_format($donated, 0, '', ' ') . ' ' . $currency : '' }}">
                            <x-avatar :src="$user->getAvatarUrl()" :frame="$user->getAvatarFrame()" alt="{{ $user->name }}" size="sm" />
                            @if ($position <= 3)
                                <span class="widget__compact-badge">{{ $position }}</span>
                            @endif
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    @else
        <div class="widget__empty">
            <x-icon path="sl.linear.hand-heart" />
            <span>{{ __('widgets.no_donors') }}</span>
        </div>
    @endif
</x-card>
