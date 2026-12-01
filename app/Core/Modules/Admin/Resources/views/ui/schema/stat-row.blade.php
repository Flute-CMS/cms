@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $id = $component->getId();
@endphp
<div class="flute-statrow" @if($id) data-flute-component="{{ $id }}" @endif>
    @foreach($component->getChildren() as $cell)
        @php
            $label = (string) $cell->getProp('label', '');
            $value = (string) $cell->getProp('value', '');
            $unit  = $cell->getProp('unit');
            $sub   = $cell->getProp('sub');
            $subVariant = (string) $cell->getProp('subVariant', '');
            $hint = $cell->getProp('hint');

            $series = $cell->getProp('series');
            $seriesLabels = (array) $cell->getProp('seriesLabels', []);
            $seriesHint = $cell->getProp('seriesHint');
            $hasSpark = is_array($series) && count($series) >= 2 && max($series) > 0;
        @endphp
        <div class="flute-statrow__cell" @if($cell->getId()) data-flute-component="{{ $cell->getId() }}" @endif>
            <div class="flute-statrow__label">
                <span class="flute-statrow__label-text" title="{{ __($label) }}">{{ __($label) }}</span>
            </div>
            <div class="flute-statrow__valuerow">
                <div class="flute-statrow__value">
                    <span data-odometer="statrow:{{ $label }}">{{ $value }}</span>@if($unit !== null && $unit !== '')<span class="flute-statrow__unit">{{ $unit }}</span>@endif
                </div>
            </div>
            {{-- One caption line under every value, always present so values stay level: the sub, then the hint. --}}
            @php
                $hasSub = $sub !== null && $sub !== '';
                $hintText = $hint ? __((string) $hint) : '';
                $caption = trim(($hasSub ? __((string) $sub) . ' ' : '') . $hintText);
            @endphp
            <div class="flute-statrow__hint" @if($caption !== '') title="{{ $caption }}" @endif>@if($hasSub)<span class="flute-statrow__sub @if($subVariant !== '')flute-statrow__sub--{{ $subVariant }}@endif">{{ __((string) $sub) }}</span> @endif{{ $hintText }}</div>
            @if($hasSpark)
                <div class="flute-statrow__spark" @if($seriesHint) title="{{ __((string) $seriesHint) }}" @endif>
                    @include('admin::partials.sparkline', ['series' => $series, 'labels' => $seriesLabels, 'mode' => 'bars'])
                </div>
            @endif
        </div>
    @endforeach
</div>
