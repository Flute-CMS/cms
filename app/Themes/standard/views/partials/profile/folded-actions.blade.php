{{-- Danger actions last, after a divider; `$dangerApart` makes the caller draw them in its own group. --}}
@php
    $quick = $foldedActions ?? [];
    $safe = array_values(array_filter($quick, static fn ($action) => $action->variant !== 'danger'));
    $danger = array_values(array_filter($quick, static fn ($action) => $action->variant === 'danger'));
@endphp
@if ($divider ?? false)
    <div class="profile__admin-dropdown-divider"></div>
@endif
<button type="button" class="profile__admin-dropdown-item" role="menuitem" data-copy="{{ url('profile/' . $user->getUrl()) }}">
    <x-icon path="sl.linear.link" aria-hidden="true" />
    <span>@t('profile.overview.copy_link')</span>
</button>
@if ($safe !== [])
    <div class="profile__admin-dropdown-divider"></div>
    @if ($dangerApart ?? false)
        <p class="profile__admin-dropdown-label">@t('profile.admin_actions.group_actions')</p>
    @endif
    @foreach ($safe as $action)
        @include('flute::partials.profile.folded-action', ['action' => $action, 'user' => $user])
    @endforeach
@endif
@if ($danger !== [] && !($dangerApart ?? false))
    <div class="profile__admin-dropdown-divider"></div>
    @foreach ($danger as $action)
        @include('flute::partials.profile.folded-action', ['action' => $action, 'user' => $user])
    @endforeach
@endif
