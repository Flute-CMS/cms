@php
    /** @var list<string> $images */
    /** @var string $name */
    $images = array_values($images ?? []);
    $count = count($images);
    $group = 'mp-' . substr(md5($name . $count), 0, 8);
@endphp
@if($count > 0)
    {{-- Screenshots open in the kit lightbox (one group; shots past the 5th are hidden links). --}}
    <section class="mp-gallery @if($count > 2) mp-gallery--mosaic @endif">
        <a class="mp-gallery__main" href="{{ $images[0] }}" data-lightbox="{{ $group }}" data-lightbox-caption="{{ __('admin-marketplace.gallery.alt', ['name' => $name, 'n' => 1]) }}">
            <img src="{{ $images[0] }}" alt="{{ __('admin-marketplace.gallery.alt', ['name' => $name, 'n' => 1]) }}" loading="lazy" decoding="async">
        </a>
        @if($count > 1)
            <div class="mp-gallery__tiles">
                @foreach($images as $i => $image)
                    @continue($i === 0)
                    @php $caption = __('admin-marketplace.gallery.alt', ['name' => $name, 'n' => $i + 1]); @endphp
                    @if($i <= 4)
                        <a class="mp-gallery__tile" href="{{ $image }}" data-lightbox="{{ $group }}" data-lightbox-caption="{{ $caption }}">
                            <img src="{{ $image }}" alt="{{ $caption }}" loading="lazy" decoding="async">
                            @if($i === min(4, $count - 1) && $count > 2)
                                <span class="mp-gallery__all">
                                    <x-icon path="sl.linear.gallery-wide" />{{ __('admin-marketplace.gallery.all', ['count' => $count]) }}
                                </span>
                            @endif
                        </a>
                    @else
                        <a href="{{ $image }}" data-lightbox="{{ $group }}" data-lightbox-caption="{{ $caption }}" hidden></a>
                    @endif
                @endforeach
            </div>
        @endif
    </section>
@endif
