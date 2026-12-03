@props(['lines' => null, 'user' => null, 'player' => null])
@php
    $viewer = $lines === null ? user()->getCurrentUser() : null;
    $lines ??= match (true) {
        $user instanceof \Flute\Core\Database\Entities\User => app(\Flute\Core\Modules\Profile\UserCard::class)->lines($user, $viewer),
        $player instanceof \Flute\Core\Database\Entities\Player => app(\Flute\Core\Players\PlayerCard::class)->lines($player, $viewer),
        default => [],
    };
    $lines = array_values(array_filter((array) $lines, static fn($line) => $line instanceof \Flute\Core\Players\Values\CardLine));
@endphp
@if ($lines !== [])
    <dl {{ $attributes->merge(['class' => 'card-lines']) }}>
        @foreach ($lines as $line)
            <div class="card-lines__row">
                <dt class="card-lines__label">
                    @if ($line->icon !== '')<x-icon :path="$line->icon" aria-hidden="true" />@endif
                    {{ __($line->label) }}
                </dt>
                <dd class="card-lines__value" title="{{ $line->value }}">
                    @if ($line->url)
                        @php($external = \Flute\Core\Support\UrlSupport::external($line->url))
                        <a hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" class="link" href="{{ $external ?? url($line->url) }}" @if ($external !== null && preg_match('#^(https?:)?//#i', $external)) target="_blank" rel="noopener nofollow" @endif>{{ $line->value }}</a>
                    @else
                        {{ $line->value }}
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>
@endif
