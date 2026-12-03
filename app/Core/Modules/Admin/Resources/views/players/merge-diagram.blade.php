@php
    /** @var string $winner */
    /** @var string|null $winnerAvatar */
@endphp
<div class="player-merge-scheme" data-merge-scheme>
    <div class="player-merge-scheme__row">
        <span class="player-merge-scheme__node player-merge-scheme__node--loser" data-merge-loser>
            <span class="player-merge-scheme__face">
                <span class="player-merge-scheme__avatar" data-merge-loser-avatar>
                    <x-icon path="sl.linear.user" />
                </span>
                <span class="player-merge-scheme__title" data-merge-loser-name>
                    {{ __('admin-players.merge.scheme.loser') }}
                </span>
            </span>
            <span class="player-merge-scheme__note" data-merge-loser-note>
                {{ __('admin-players.merge.scheme.loser_note') }}
            </span>
        </span>

        <x-icon path="sl.linear.arrow-right" class="player-merge-scheme__arrow" />

        <span class="player-merge-scheme__node player-merge-scheme__node--winner">
            <span class="player-merge-scheme__face">
                <span class="player-merge-scheme__avatar">
                    @if(!empty($winnerAvatar))
                        <img src="{{ $winnerAvatar }}" alt="" loading="lazy" data-img-error="remove">
                    @else
                        <x-icon path="sl.linear.user-circle" />
                    @endif
                </span>
                <span class="player-merge-scheme__title">{{ $winner }}</span>
            </span>
            <span class="player-merge-scheme__note">{{ __('admin-players.merge.scheme.winner_note') }}</span>
        </span>
    </div>

    <ul class="player-merge-scheme__list">
        <li><x-icon path="sl.linear.check-circle" />{{ __('admin-players.merge.scheme.moves') }}</li>
        <li><x-icon path="sl.linear.check-circle" />{{ __('admin-players.merge.scheme.keeps') }}</li>
        <li><x-icon path="sl.linear.restart" />{{ __('admin-players.merge.scheme.reversible') }}</li>
    </ul>
</div>
<script src="@at('Core/Modules/Admin/Packages/Players/Resources/assets/js/player-merge.js', true)" defer @nonce></script>
