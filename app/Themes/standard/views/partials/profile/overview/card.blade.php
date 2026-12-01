@php
    $cardBody = $card->getContent($user);
    $cardUrl = $card->getUrl($user);
@endphp
@if (trim($cardBody) !== '')
<section class="profile-overview__card profile-overview__card--s{{ $span }}@if (!$card->isWide()) profile-overview__card--tile @endif" data-overview-card="{{ $card->getId() }}">
    <header class="profile-overview__card-head">
        @if ($card->getIcon())
            <x-icon path="{{ $card->getIcon() }}" class="profile-overview__card-icon" aria-hidden="true" />
        @endif
        <h2 class="profile-overview__card-title">{{ $card->getTitle() }}</h2>
        @if ($card->getSubtitle())
            <span class="profile-overview__card-subtitle">{{ $card->getSubtitle() }}</span>
        @endif
        @if ($cardUrl)
            <a hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" class="profile-overview__card-go" href="{{ $cardUrl }}" data-tooltip="{{ __('def.open') }}"
                aria-label="{{ __('def.open') }}: {{ $card->getTitle() }}">
                <x-icon path="sl.linear.arrow-right-up" aria-hidden="true" />
            </a>
        @endif
    </header>
    <div class="profile-overview__card-body">{!! $cardBody !!}</div>
</section>
@endif
