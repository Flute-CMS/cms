@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
    $items = (array) $component->getProp('items', []);
@endphp
<div class="flute-stats-strip" @if($component->getId()) data-flute-component="{{ $component->getId() }}" @endif>
    @foreach($items as $item)
        <div class="flute-stats-strip__item @if(!empty($item['tone'])) flute-stats-strip__item--{{ $item['tone'] }} @endif">
            <span class="flute-stats-strip__value" data-odometer="strip:{{ $item['label'] ?? '' }}">{{ $item['value'] ?? '—' }}</span>
            <span class="flute-stats-strip__label">{{ __((string) ($item['label'] ?? '')) }}</span>
            @if(!empty($item['hint']))
                <span class="flute-stats-strip__hint">{{ __((string) $item['hint']) }}</span>
            @endif
            @if(!empty($item['spark']) && count((array) $item['spark']) >= 2)
                <span class="flute-stats-strip__spark">
                    @include('admin::partials.sparkline', [
                        'series' => (array) $item['spark'],
                        'labels' => (array) ($item['sparkLabels'] ?? []),
                        'mode' => 'bars',
                        'tone' => ($item['tone'] ?? '') === 'success' ? 'positive' : (($item['tone'] ?? '') === 'danger' ? 'danger' : 'accent'),
                    ])
                </span>
            @endif
        </div>
    @endforeach
    @foreach($component->getChildren() as $child)
        {!! $render($child) !!}
    @endforeach
</div>
