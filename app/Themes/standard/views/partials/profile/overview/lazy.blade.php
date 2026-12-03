{{-- Response to `#ov-lazy`: appends the cards to the grid and removes the skeleton row. --}}
@foreach ($cards as $card)
    @include('flute::partials.profile.overview.card', ['card' => $card, 'user' => $user, 'span' => $settings->span($card->getId(), $card->isWide())])
@endforeach
@for ($i = 0; $i < $skeletons; $i++)
    <div id="ov-skel-{{ $i }}" hx-swap-oob="delete"></div>
@endfor
<div id="ov-lazy" hx-swap-oob="delete"></div>
