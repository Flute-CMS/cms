<x-card class="widget widget--users-today">
    <x-slot name="header">
        <h5 class="widget__title">
            <span class="widget__title-icon"><x-icon path="sl.linear.users-group-two-rounded" /></span>
            {{ __('widgets.users_today') }}
        </h5>
    </x-slot>
    <div hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true">
        @if (!empty($users))
            @php($mode = $display_type ?? 'text')
            @if ($mode === 'avatar' || $mode === 'compact')
                <div class="widget__avatars {{ $mode === 'compact' ? 'widget__avatars--stack' : '' }}">
                    @foreach ($users as $user)
                        <x-link href="{{ url('profile/' . $user->getUrl()) }}" data-user-card data-tooltip="{{ $user->name }}" title="{{ $user->name }}">
                            <x-avatar :src="$user->getAvatarUrl()" :frame="$user->getAvatarFrame()" alt="{{ $user->name }}" :size="$mode === 'compact' ? 'sm' : null" />
                        </x-link>
                    @endforeach
                </div>
            @else
                <div class="widget__names">
                    @foreach ($users as $user)
                        <x-link href="{{ url('profile/' . $user->getUrl()) }}" data-user-card>{!! $user->getDisplayName() !!}</x-link>
                    @endforeach
                </div>
            @endif
        @else
            <div class="widget__empty">
                <x-icon path="sl.linear.sad-circle" />
                <span>{{ __('widgets.no_users') }}</span>
            </div>
        @endif
    </div>
</x-card>
