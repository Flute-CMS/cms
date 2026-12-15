@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $items = (array) $component->getProp('items', []);
    $columns = (int) $component->getProp('columns', 1);
    $tiles = $component->getProp('layout') === 'tiles';
@endphp
<dl class="flute-facts @if($columns > 1) flute-facts--split @endif @if($tiles) flute-facts--tiles @endif" @if($component->getId()) data-flute-component="{{ $component->getId() }}" @endif>
    @foreach($items as $item)
        @php
            $value = (string) ($item['value'] ?? '');
            $copyable = !empty($item['copy']) && $value !== '' && $value !== '—';
        @endphp
        <div class="flute-facts__row @if(!empty($item['stack'])) flute-facts__row--stack @endif @if(!empty($item['wide'])) flute-facts__row--wide @endif">
            <dt class="flute-facts__label">{{ __((string) ($item['label'] ?? '')) }}</dt>
            <dd class="flute-facts__value">
                @if(!empty($item['dot']))
                    <span class="flute-dot flute-dot--{{ $item['dot'] }}"></span>
                @endif
                <span class="flute-facts__text" @if(!empty($item['display'])) title="{{ $value }}" @endif>{{ $value === '' ? '—' : ($item['display'] ?? $value) }}</span>
                @if($copyable)
                    <button
                        type="button"
                        class="flute-facts__copy"
                        data-flute-copy="{{ $value }}"
                        data-tooltip="{{ __('def.copy') }}"
                        aria-label="{{ __('def.copy') }}"
                    >
                        <x-icon path="sl.linear.copy" />
                    </button>
                @endif
            </dd>
        </div>
    @endforeach
</dl>
