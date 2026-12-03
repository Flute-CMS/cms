@php
    $u = user()->getCurrentUser();
    $avatar = $u->getAvatarUrl();
@endphp

<li class="navbar__profile-wrapper">
    <button class="navbar__profile-trigger" data-profile-toggle
        aria-label="{{ __('def.profile') }} {{ $u->name }}"
        aria-expanded="false" aria-haspopup="true">
        <img data-profile-avatar data-avatar-user="{{ $u->id }}" src="{{ $avatar }}" alt="{{ $u->name }}" width="32" height="32" decoding="async">
        <span class="navbar__profile-presence {{ $u->isOnline() ? 'is-online' : '' }}" aria-hidden="true"></span>
    </button>

    @include('flute::components.header.profile-menu')
</li>
