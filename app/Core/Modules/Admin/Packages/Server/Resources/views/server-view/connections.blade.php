@php
    /** @var list<\Flute\Core\Servers\Values\ConnectionCard> $cards */
    use Flute\Core\Servers\Values\Health;
    $tone = fn (Health $h) => match ($h) {
        Health::Ok => 'success',
        Health::Warn => 'warning',
        Health::Error => 'danger',
        Health::NotConfigured => 'muted',
    };
    $healthLabel = fn (Health $h) => __('admin-server.connections.health.' . $h->value);
@endphp
@if(count($cards) > 0)
    <div class="flute-server-conn__grid">
        @foreach($cards as $card)
            <div class="flute-server-conn__card flute-server-conn__card--{{ $tone($card->health) }}">
                <div class="flute-server-conn__head">
                    @if($card->icon)<span class="flute-server-conn__icon"><x-icon :path="$card->icon" /></span>@endif
                    <span class="flute-server-conn__label">{{ $card->label }}</span>
                    <span class="flute-server-conn__health">
                        <span class="flute-dot flute-dot--{{ $tone($card->health) }}"></span>
                        {{ $card->verdict ?? $healthLabel($card->health) }}
                    </span>
                </div>
                @if($card->statusText)
                    <div class="flute-server-conn__status">{{ $card->statusText }}</div>
                @endif
                @if($card->actionLabel && $card->actionUrl)
                    <a class="flute-ui-button flute-ui-button--secondary flute-ui-button--sm flute-server-conn__action" href="{{ $card->actionUrl }}">
                        <span>{{ $card->actionLabel }}</span>
                        <x-icon path="sl.linear.arrow-right" />
                    </a>
                @endif
            </div>
        @endforeach
    </div>
@else
    <div class="flute-sv-empty">
        <x-icon path="sl.linear.widget" />
        <p>{{ __('admin-server.integrations.no_connections') }}</p>
    </div>
@endif
