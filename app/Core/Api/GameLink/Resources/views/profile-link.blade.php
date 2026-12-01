@php
    /** @var \Flute\Core\Database\Entities\LinkCode|null $code */
    /** @var array<string, mixed>|null $claim */
    /** @var int|null $deadline unix time the code / claim dies */
    /** @var string|null $left */
    /** @var list<array{id: ?int, icon: string, title: string, type: ?string, ref: string, url: ?string}> $identities */
    /** @var array{merged: ?string}|null $result */
    /** @var array<string, string> $commands link command => the games it is typed in */
    /** @var bool $offline some linked server lets players in without a licence */
@endphp
<section class="us-group us-connections us-game-link" id="us-game-link"
    data-wire-fragment="{{ \Flute\Core\Api\GameLink\ProfileLinkBlock::FRAGMENT }}" data-wire-surface="profile.edit">
    <header class="us-group__head">
        <h3 class="us-group__title">{{ __('gamelink.profile.title') }}</h3>
        <p class="us-group__desc">{{ __('gamelink.profile.description') }}</p>
    </header>

    @if ($claim)
        @include('gamelink::profile-claim', ['claim' => $claim, 'deadline' => $deadline, 'left' => $left])
    @endif

    @if ($result)
        <div class="us-link-result" role="status">
            <x-icon path="sl.linear.check-circle" />
            <div>
                <p class="us-link-result__title">{{ __('gamelink.profile.done') }}</p>
                @if ($result['merged'] !== null)
                    <p class="us-link-result__text">
                        {{ $result['merged'] !== ''
                            ? __('gamelink.profile.done_merged', ['%name%' => $result['merged']])
                            : __('gamelink.profile.done_merged_unnamed') }}
                    </p>
                @endif
            </div>
        </div>
    @endif

    @if (!$code && !$claim && count($identities) === 0)
        <div class="us-link-cta">
            <span class="us-link-cta__mark" aria-hidden="true"><x-icon path="sl.linear.gamepad" /></span>
            <div class="us-link-cta__body">
                <p class="us-link-cta__title">{{ __('gamelink.profile.empty_title') }}</p>
                <p class="us-link-cta__text">{{ __('gamelink.profile.link_hint') }}</p>
            </div>
            <x-wire.form surface="profile.edit" action="{{ \Flute\Core\Api\GameLink\ProfileLinkBlock::ACTION }}">
                <x-button type="primary" size="small" class="w-auto" submit>
                    {{ __('gamelink.profile.generate') }}
                </x-button>
            </x-wire.form>
        </div>
    @endif

    <ul class="us-conn-list" role="list">
        @foreach ($identities as $identity)
            <li class="us-conn is-linked">
                <span class="us-conn__mark" aria-hidden="true"><x-icon path="{{ $identity['icon'] }}" /></span>
                <div class="us-conn__body">
                    <span class="us-conn__name">{{ $identity['title'] }}</span>
                    <span class="us-conn__meta">
                        @if ($identity['type'])
                            <span>{{ $identity['type'] }}</span>
                        @endif
                        @if ($identity['url'])
                            <a class="us-conn__ref" href="{{ $identity['url'] }}" target="_blank" rel="noopener noreferrer">{{ $identity['ref'] }}</a>
                        @else
                            <span class="us-conn__ref">{{ $identity['ref'] }}</span>
                        @endif
                    </span>
                </div>
                <div class="us-conn__action">
                    <x-wire.form surface="profile.edit" action="{{ \Flute\Core\Api\GameLink\ProfileLinkBlock::UNLINK }}"
                        confirm="{{ __('gamelink.profile.unlink_confirm', ['%name%' => $identity['title']]) }}">
                        <input type="hidden" name="identity" value="{{ $identity['id'] }}">
                        <x-button type="ghost" size="small" class="w-auto us-conn__unlink" submit>
                            {{ __('gamelink.profile.unlink') }}
                        </x-button>
                    </x-wire.form>
                </div>
            </li>
        @endforeach

        @if (!$code && !$claim && count($identities) > 0)
            <li class="us-conn">
                <span class="us-conn__mark" aria-hidden="true"><x-icon path="tb.outline.plus" /></span>
                <div class="us-conn__body">
                    <span class="us-conn__name">{{ __('gamelink.profile.link_more') }}</span>
                    <span class="us-conn__meta">{{ __('gamelink.profile.link_hint') }}</span>
                </div>
                <div class="us-conn__action">
                    <x-wire.form surface="profile.edit" action="{{ \Flute\Core\Api\GameLink\ProfileLinkBlock::ACTION }}">
                        <x-button type="tertiary" size="small" class="w-auto" submit>
                            {{ __('gamelink.profile.generate') }}
                        </x-button>
                    </x-wire.form>
                </div>
            </li>
        @endif
    </ul>

    @if ($code)
        <div class="us-link" data-gamelink-waiting="{{ $code->code }}:code">
            <div class="us-link__status" role="status">
                <x-spinner size="sm" label="{{ __('gamelink.profile.waiting') }}" />
                <div class="us-link__status-text">
                    <p>{{ __('gamelink.profile.waiting') }}</p>
                    <p class="us-link__expiry">
                        {{ __('gamelink.profile.expires_in') }}
                        <span class="us-countdown" data-countdown="{{ max(0, $deadline - time()) }}">{{ $left }}</span>
                        · {{ __('gamelink.profile.single_use') }}
                    </p>
                </div>
                <x-wire.form surface="profile.edit" action="{{ \Flute\Core\Api\GameLink\ProfileLinkBlock::ACTION }}">
                    <x-button type="ghost" size="small" class="w-auto" submit>
                        <x-icon path="sl.linear.restart" />
                        {{ __('gamelink.profile.regenerate') }}
                    </x-button>
                </x-wire.form>
            </div>

            <p class="us-link__lead">{{ __('gamelink.profile.step_command') }}</p>
            <div class="us-link__cmds">
                @foreach ($commands as $command => $games)
                    <button type="button" class="us-link__cmd" data-copy="{{ $command }} {{ $code->code }}" data-copied="{{ __('def.copied') }}">
                        <span class="us-link__game">{{ $games }}</span>
                        <code>{{ $command }} {{ $code->code }}</code>
                        <span class="us-link__copy"><x-icon path="sl.linear.copy" /><span data-copy-label>{{ __('def.copy') }}</span></span>
                    </button>
                @endforeach
            </div>
            <p class="us-link__hint">{{ __('gamelink.profile.step_done') }} {{ __('gamelink.profile.merge_text') }}</p>
            @if ($offline)
                <p class="us-link__hint">{{ __('gamelink.profile.offline_note') }}</p>
            @endif

            <details class="us-link__trouble">
                <summary>{{ __('gamelink.profile.trouble_q') }}<x-icon path="sl.linear.alt-arrow-down" /></summary>
                <p>{{ __('gamelink.profile.trouble') }}</p>
            </details>
        </div>
    @endif
</section>
