@php
    /** @var list<array{title: string, text: string, docs: ?string}> $features */
@endphp
@if($features !== [])
    <section class="mp-section">
        <h2 class="mp-section__title">{{ __('admin-marketplace.labels.features') }}</h2>
        <ul class="mp-features">
            @foreach($features as $feature)
                <li class="mp-feature">
                    <h3 class="mp-feature__title">{{ $feature['title'] }}</h3>
                    <p class="mp-feature__text">{{ $feature['text'] }}</p>
                    @if($feature['docs'] !== null)
                        <a class="mp-feature__docs" href="{{ $feature['docs'] }}" target="_blank" rel="noopener noreferrer">
                            {{ __('admin-marketplace.labels.docs') }}<x-icon path="sl.linear.square-arrow-right-up" />
                        </a>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
@endif
