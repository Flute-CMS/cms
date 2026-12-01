@php
    /** @var array<string, mixed> $row */
    $enabled = !empty($row['enabled']);
    $hidden = $enabled && !empty($row['noCurrency']);
    $missing = !empty($row['driverMissing']);
    $name = (string) ($row['name'] ?? '');
@endphp
<div class="flute-gateway-card @if($missing) flute-gateway-card--missing @endif">
    <div class="flute-gateway-card__head">
        @if(!empty($row['image']))
            <img class="flute-gateway-card__logo" src="{{ url((string) $row['image']) }}" alt="" loading="lazy">
        @elseif(!$missing)
            <span class="flute-gateway-card__logo flute-gateway-card__logo--initial" aria-hidden="true">{{ mb_strtoupper(mb_substr($name, 0, 1)) }}</span>
        @endif
        <div class="flute-gateway-card__identity">
            <span class="flute-gateway-card__name">{{ $name }}</span>
            @if($missing && !empty($row['moduleUrl']))
                <a class="flute-gateway-card__adapter" href="{{ $row['moduleUrl'] }}">{{ __('admin-payment.groups.find_module') }}</a>
            @elseif(!empty($row['driver']))
                <span class="flute-gateway-card__adapter">{{ $row['driver'] }}</span>
            @endif
        </div>
        @if(!$missing)
            <span class="flute-surface-badge @if($enabled && !$hidden) flute-surface-badge--success @endif">
                {{ __($hidden ? 'admin-payment.status.no_currency' : ($enabled ? 'admin-payment.status.on' : 'admin-payment.status.off')) }}
            </span>
        @endif
    </div>
    @if(!$missing)
        <div class="flute-gateway-card__facts">
            <span class="flute-gateway-card__fact">
                <span class="flute-gateway-card__fact-label">{{ __('admin-payment.fields.fee.label') }}</span>
                <span class="flute-gateway-card__fact-value">{{ $row['fee'] ?? 0 }}%</span>
            </span>
            <span class="flute-gateway-card__fact">
                <span class="flute-gateway-card__fact-label">{{ __('admin-payment.fields.bonus.label') }}</span>
                <span class="flute-gateway-card__fact-value">{{ $row['bonus'] ?? 0 }}%</span>
            </span>
        </div>
    @endif
</div>
