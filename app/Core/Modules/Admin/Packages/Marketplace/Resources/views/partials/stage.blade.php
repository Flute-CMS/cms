@php
    /** @var list<array{title: string, text: string, docs: ?string, media: array{type: string, url: string, webm: ?string, poster: ?string}}> $slides */
    $group = 'mp-stage-' . substr(md5((string) $name), 0, 8);
@endphp
<section class="mp-stage" data-mp-stage aria-label="{{ __('admin-marketplace.labels.screenshots') }}">
    @foreach($slides as $i => $slide)
        @php $media = $slide['media']; @endphp
        @if($media['type'] === 'video')
            <a class="mp-stage__slide" data-mp-slide @if($i > 0) hidden @endif href="{{ $media['url'] }}" data-lightbox="{{ $group }}" data-lightbox-caption="{{ $slide['title'] }}">
                <video data-mp-clip muted loop playsinline preload="{{ $media['poster'] === null ? 'metadata' : 'none' }}" @if($media['poster'] !== null) poster="{{ $media['poster'] }}" @endif aria-label="{{ $slide['title'] }}">
                    @if($media['webm'] !== null)
                        <source src="{{ $media['webm'] }}" type="video/webm">
                    @endif
                    <source src="{{ $media['url'] }}" type="video/mp4">
                </video>
            </a>
        @else
            <a class="mp-stage__slide" data-mp-slide @if($i > 0) hidden @endif href="{{ $media['url'] }}" data-lightbox="{{ $group }}" data-lightbox-caption="{{ $slide['title'] }}">
                <img src="{{ $media['url'] }}" alt="{{ $slide['title'] }}" loading="lazy" decoding="async">
            </a>
        @endif
    @endforeach

    @if(count($slides) > 1)
        <div class="mp-stage__thumbs">
            @foreach($slides as $i => $slide)
                <button type="button" class="mp-stage__thumb" data-mp-thumb aria-pressed="{{ $i === 0 ? 'true' : 'false' }}" aria-label="{{ $slide['title'] }}" data-tooltip="{{ $slide['title'] }}">
                    @if($slide['media']['type'] === 'video' && $slide['media']['poster'] === null)
                        <video src="{{ $slide['media']['url'] }}" muted playsinline preload="metadata" tabindex="-1" aria-hidden="true"></video>
                    @else
                        <img src="{{ $slide['media']['poster'] ?? $slide['media']['url'] }}" alt="" loading="lazy" decoding="async">
                    @endif
                </button>
            @endforeach
        </div>
    @endif
</section>
