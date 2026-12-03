@php
    $profileUrl = $account ? url('profile/' . $account->getUrl()) : url('players/' . $player->id);
@endphp
<div class="pf-host">
    <div class="dc-card">
        <div class="dc-card__banner"></div>

        <a href="{{ $profileUrl }}" hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true"
            class="dc-card__avatar" data-tooltip="{{ __('profile.view') }}">
            <x-avatar :src="$account?->getAvatarUrl()" :alt="$name" :fallback="mb_strtoupper(mb_substr($name, 0, 1))" />
        </a>

        <div class="dc-card__body">
            <div class="dc-card__name-row">
                <h4 class="dc-card__name">
                    @if ($account)
                        <x-user-name :user="$account" :color="false" />
                    @else
                        {{ $name }}
                    @endif
                </h4>
            </div>

            @if ($badges !== [])
                <div class="dc-roles">
                    @foreach ($badges as $badge)
                        <span class="dc-role">{{ __($badge->label) }}</span>
                    @endforeach
                </div>
            @endif

            <x-card-lines :lines="$lines" class="dc-lines" />

            <x-player-actions :player="$player" icons class="dc-card__actions" />
            <div class="dc-card__foot">
                <x-button type="tertiary" size="small" class="dc-card__open" :href="$profileUrl" :swap="true">
                    <x-icon path="sl.linear.user-circle" aria-hidden="true" />
                    {{ __('profile.view') }}
                </x-button>
                </div>
        </div>
    </div>
</div>
