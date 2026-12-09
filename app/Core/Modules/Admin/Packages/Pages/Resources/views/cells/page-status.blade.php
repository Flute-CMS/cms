@php
    $loggedIn = !empty($row['visibleOnlyForLoggedIn']);
    $guests   = !empty($row['visibleOnlyForGuests']);
@endphp
@if(!empty($row['section']))
    <span class="flute-badge flute-badge--muted" data-tooltip="{{ __('admin-pages.status.section_hint') }}"><x-icon path="sl.linear.tag" />{{ __('admin-pages.status.section') }}</span>
@elseif(!empty($row['site']) && empty($row['published']))
    <span class="flute-badge flute-badge--muted"><x-icon path="sl.linear.pen-new-square" />{{ __('admin-pages.status.draft') }}</span>
@elseif($loggedIn)
    <span class="flute-badge flute-badge--success"><x-icon path="sl.linear.lock" />{{ __('admin-pages.status.members') }}</span>
@elseif($guests)
    <span class="flute-badge flute-badge--warning"><x-icon path="sl.linear.user" />{{ __('admin-pages.status.guests') }}</span>
@else
    <span class="flute-badge flute-badge--muted"><x-icon path="sl.linear.global" />{{ __('admin-pages.status.public') }}</span>
@endif
