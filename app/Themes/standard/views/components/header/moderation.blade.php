@php
    $moderation = app(\Flute\Core\Moderation\Inbox::class);
    $moderator = \Flute\Core\Players\Actor::fromUser(user()->getCurrentUser());
    $waiting = $moderation->opensFor($moderator) ? app(\Flute\Core\Moderation\InboxTally::class)->count($moderator) : null;
@endphp
@if ($waiting !== null)
    <li class="navbar__moderation" hx-boost="false">
        <button type="button" class="navbar__notifications" data-dropdown-open="staff-peek"
            data-tooltip="{{ __('staff.title') }}" aria-haspopup="dialog" aria-expanded="false"
            aria-label="{{ $waiting > 0 ? __('staff.title') . '. ' . __('staff.waiting', ['count' => $waiting]) : __('staff.title') }}">
            <x-icon path="sl.linear.shield-check" aria-hidden="true" />
            <span class="navbar__moderation-count" aria-hidden="true" data-staff-count=":waiting" @if ($waiting === 0) hidden @endif>{{ $waiting > 99 ? '99+' : $waiting }}</span>
        </button>
        <div class="popover staff-peek" data-dropdown="staff-peek" data-dropdown-placement="bottom-end"
            role="dialog" aria-label="{{ __('staff.title') }}">
            <div data-staff-peek="{{ url('staff/peek') }}">
                <div class="staff-peek__head">
                    <span class="staff-peek__title">@t('staff.title')</span>
                    <a class="link" href="{{ url('staff') }}">@t('staff.peek.open')</a>
                </div>
                <div class="staff-peek__skeleton" aria-hidden="true">
                    @for ($i = 0; $i < 3; $i++)
                        <x-skeleton width="{{ 70 - $i * 12 }}%" height="12px" radius="100px" />
                        <x-skeleton width="{{ 48 + $i * 8 }}%" height="10px" radius="100px" />
                    @endfor
                </div>
            </div>
            <template>
                <div class="staff-peek__head">
                    <span class="staff-peek__title">@t('staff.title')</span>
                    <a class="link" href="{{ url('staff') }}">@t('staff.peek.open')</a>
                </div>
                <div class="staff-peek__state" role="alert">
                    <p class="staff__note">@t('staff.peek.error')</p>
                    <button type="button" class="button button--sm button--tertiary" data-staff-peek-retry>@t('staff.peek.retry')</button>
                </div>
            </template>
        </div>
    </li>
@endif
