@php
    /** @var \Flute\Core\Ai\AiOffer $offer */
    $offerUrl = ai()->offerUrl();
@endphp
@if($offerUrl !== '')
    <a href="{{ $offerUrl }}" hx-boost="false" @isset($linkClass) class="{{ $linkClass }}" @endisset @isset($linkRole) role="{{ $linkRole }}" @endisset
        @if($offer->external()) target="_blank" rel="noopener noreferrer" @endif>{{ $linkLabel ?? $offer->action() }}</a>
@endif
