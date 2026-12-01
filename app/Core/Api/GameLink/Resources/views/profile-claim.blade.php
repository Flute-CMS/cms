@php
    /** @var array<string, mixed> $claim see ProfileLinkBlock::claim() */
    /** @var int $deadline */
    /** @var string $left */
    $game = $claim['game'];
    $block = \Flute\Core\Api\GameLink\ProfileLinkBlock::class;
@endphp
<div class="us-claim {{ $claim['conflict'] ? 'is-conflict' : '' }}" role="region" aria-labelledby="us-claim-title"
    data-gamelink-waiting="{{ $claim['code'] }}:claim">
    @if ($claim['conflict'])
        <p class="us-claim__title" id="us-claim-title">{{ __('gamelink.claim.conflict_title') }}</p>
        <p class="us-claim__lead">
            {{ __('gamelink.claim.conflict_text', ['%name%' => $game['title'], '%type%' => $game['type'] ?? $game['title']]) }}
        </p>
        <div class="us-claim__actions">
            <x-wire.form surface="profile.edit" action="{{ $block::REJECT }}">
                <input type="hidden" name="claim" value="{{ $claim['id'] }}">
                <x-button type="tertiary" size="small" class="w-auto" submit>{{ __('gamelink.claim.dismiss') }}</x-button>
            </x-wire.form>
        </div>
    @else
        <p class="us-claim__title" id="us-claim-title">{{ __('gamelink.claim.title') }}</p>
        <p class="us-claim__lead">
            {{ $claim['server']
                ? __('gamelink.claim.lead_server', ['%server%' => $claim['server']])
                : __('gamelink.claim.lead') }}
        </p>

        <div class="us-claim__sides">
            <div class="us-claim__side">
                <span class="us-claim__label">{{ __('gamelink.claim.site_side') }}</span>
                <span class="us-claim__name">{{ $claim['site']['name'] }}</span>
                @if ($claim['site']['login'])
                    <span class="us-claim__sub">{{ '@' . $claim['site']['login'] }}</span>
                @endif
                <dl class="us-claim__facts">
                    <div>
                        <dt>{{ __('gamelink.claim.balance') }}</dt>
                        <dd>{{ $claim['site']['balance'] }} {{ $claim['site']['currency'] }}</dd>
                    </div>
                </dl>
            </div>

            <span class="us-claim__join" aria-hidden="true"><x-icon path="tb.outline.plus" /></span>

            <div class="us-claim__side">
                <span class="us-claim__label">{{ __('gamelink.claim.game_side') }}</span>
                <span class="us-claim__name">
                    <x-icon path="{{ $game['icon'] }}" aria-hidden="true" />
                    {{ $game['title'] }}
                </span>
                <span class="us-claim__sub">
                    {{ $game['type'] ? $game['type'] . ' · ' : '' }}<span class="us-conn__ref">{{ $game['ref'] }}</span>
                </span>
                @if ($claim['known'])
                    <dl class="us-claim__facts">
                        @if ($claim['first_seen'])
                            <div><dt>{{ __('gamelink.claim.first_seen') }}</dt><dd>{{ $claim['first_seen'] }}</dd></div>
                        @endif
                        @if ($claim['last_seen'])
                            <div><dt>{{ __('gamelink.claim.last_seen') }}</dt><dd>{{ $claim['last_seen'] }}</dd></div>
                        @endif
                        <div><dt>{{ __('gamelink.claim.deliveries') }}</dt><dd>{{ $claim['deliveries'] }}</dd></div>
                        @foreach ($claim['lines'] as $line)
                            <div><dt>{{ $line['label'] }}</dt><dd>{{ $line['value'] }}</dd></div>
                        @endforeach
                    </dl>
                @else
                    <p class="us-claim__note">{{ __('gamelink.claim.new_player') }}</p>
                @endif
            </div>
        </div>

        <ul class="us-claim__outcome" role="list">
            <li><x-icon path="sl.linear.arrow-right" aria-hidden="true" />{{ __('gamelink.claim.moves') }}</li>
            <li><x-icon path="sl.linear.arrow-right" aria-hidden="true" />{{ __('gamelink.claim.deliver') }}</li>
            <li><x-icon path="tb.outline.equal" aria-hidden="true" />{{ __('gamelink.claim.stays') }}</li>
        </ul>

        <div class="us-claim__actions">
            <x-wire.form surface="profile.edit" action="{{ $block::CONFIRM }}">
                <input type="hidden" name="claim" value="{{ $claim['id'] }}">
                <x-button type="primary" size="small" class="w-auto" submit withLoading>{{ __('gamelink.claim.confirm') }}</x-button>
            </x-wire.form>
            <x-wire.form surface="profile.edit" action="{{ $block::REJECT }}">
                <input type="hidden" name="claim" value="{{ $claim['id'] }}">
                <x-button type="ghost" size="small" class="w-auto" submit>{{ __('gamelink.claim.reject') }}</x-button>
            </x-wire.form>
            <span class="us-claim__timer">
                {{ __('gamelink.claim.expires_in') }}
                <span class="us-countdown" data-countdown="{{ max(0, $deadline - time()) }}">{{ $left }}</span>
            </span>
        </div>
    @endif
</div>
