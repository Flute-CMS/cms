@foreach ($cards as $card)
    @include('flute::partials.profile.overview.card', ['card' => $card, 'user' => $user, 'span' => $settings->span($card->getId(), $card->isWide())])
@endforeach
@foreach ($skeletons as $i => $span)
    <section class="profile-overview__card profile-overview__card--s{{ $span }} profile-overview__card--tile profile-overview__card--lazy" id="ov-skel-{{ $i }}" aria-hidden="true">
        <header class="profile-overview__card-head">
            <x-skeleton width="1.25rem" height="1.25rem" radius="var(--radius-sm)" />
            <x-skeleton width="45%" height="1rem" />
        </header>
        <div class="profile-overview__card-body">
            <x-skeleton width="40%" height="2rem" />
            <x-skeleton width="70%" height="0.875rem" />
            <x-skeleton width="55%" height="0.875rem" />
        </div>
    </section>
@endforeach
