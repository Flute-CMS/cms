@php
    /** @var list<array{text: string, docs: ?string}> $conditions what the module needs besides other modules */
@endphp
@if($conditions !== [])
    <section class="mp-section">
        <h2 class="mp-section__title">{{ __('admin-marketplace.labels.conditions') }}</h2>
        <ul class="mp-conditions">
            @foreach($conditions as $condition)
                <li class="mp-conditions__item">
                    @if($condition['docs'] !== null)
                        <a href="{{ $condition['docs'] }}" target="_blank" rel="noopener noreferrer">{{ $condition['text'] }}<x-icon path="sl.linear.square-arrow-right-up" /></a>
                    @else
                        {{ $condition['text'] }}
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
@endif
