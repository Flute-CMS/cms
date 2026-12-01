<span class="profile-stats__label">{{ $fact['label'] }}</span>
<span class="profile-stats__value">
    @if (!empty($fact['online']))
        <span class="profile-stats__dot" aria-hidden="true"></span>
    @endif
    <span data-odometer>{{ $fact['value'] }}</span>
    @if (!empty($fact['topup']))
        <x-icon path="tb.outline.plus" class="profile-stats__go" aria-hidden="true" />
    @elseif (!empty($fact['href']))
        <x-icon path="sl.linear.arrow-right-up" class="profile-stats__go" aria-hidden="true" />
    @endif
</span>
