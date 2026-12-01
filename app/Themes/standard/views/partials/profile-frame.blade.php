{{-- Parent must be a .pf-host. Always rendered so profile-live.js can toggle it. --}}
@php($pfUrl = $frame ?? $user->getProfileFrame())
<span class="pf-layer" data-pf-user="{{ $user->id }}" aria-hidden="true"
    @if ($pfUrl) style="--pf-img:url('{{ $pfUrl }}')" @else hidden @endif></span>
