@php($focus = media_focus((string) $image['image']))
<figure class="fs-gallery__item" data-fs-slot="card">
    <a class="fs-gallery__link" href="{{ asset($image['image']) }}" data-lightbox="{{ $group }}"
        @if (!empty($image['caption'])) data-lightbox-caption="{{ $image['caption'] }}" @endif>
        <img class="fs-gallery__img" src="{{ asset($image['image']) }}" alt="{{ $image['alt'] ?? '' }}" loading="lazy" decoding="async"
            @if ($focus !== '') style="object-position: {{ $focus }}" @endif>
    </a>
    @if (!empty($image['caption']))
        <figcaption class="fs-gallery__caption">{{ $image['caption'] }}</figcaption>
    @endif
</figure>
