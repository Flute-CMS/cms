{{-- Account-menu entries from providers: a fragment opens in the quick-action modal, the balance through the top-up trigger. --}}
@foreach ($items as $item)
    @php
        $itemModal = \Flute\Core\Surfaces\QuickActionSurface::MODAL;
        $itemCounter = in_array($item->counter, [null, '', 0, '0'], true) ? null : $item->counter;
    @endphp
    @if ($item->fragment)
        <button type="button" class="profile-dropdown__menu-item" data-modal-open="{{ $itemModal }}"
            hx-get="{{ url($item->fragment->path()) }}" hx-target="#{{ $itemModal }}-content"
            hx-swap="innerHTML" hx-select="unset" hx-disinherit="*" data-no-prefetch>
            @if ($item->icon !== '')<x-icon :path="$item->icon" class="profile-dropdown__menu-icon" aria-hidden="true" />@endif
            <span class="profile-dropdown__menu-label">{{ __($item->label) }}</span>
            @if ($itemCounter !== null)<x-badge size="small">{{ $itemCounter }}</x-badge>@endif
        </button>
    @elseif ($canTopUp && $item->url === route('lk'))
        <x-topup class="profile-dropdown__menu-item">
            @if ($item->icon !== '')<x-icon :path="$item->icon" class="profile-dropdown__menu-icon" aria-hidden="true" />@endif
            <span class="profile-dropdown__menu-label">{{ __($item->label) }}</span>
            @if ($itemCounter !== null)<x-badge size="small">{{ $itemCounter }}</x-badge>@endif
        </x-topup>
    @elseif ($item->url)
        <a href="{{ url($item->url) }}" class="profile-dropdown__menu-item">
            @if ($item->icon !== '')<x-icon :path="$item->icon" class="profile-dropdown__menu-icon" aria-hidden="true" />@endif
            <span class="profile-dropdown__menu-label">{{ __($item->label) }}</span>
            @if ($itemCounter !== null)<x-badge size="small">{{ $itemCounter }}</x-badge>@endif
        </a>
    @endif
@endforeach
