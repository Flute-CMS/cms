@props(['filters' => [], 'base' => '', 'query' => [], 'reset' => null, 'label' => null])
@php
    $query = (array) $query;
    $link = static function (array $drop) use ($base, $query): string {
        $rest = http_build_query(array_diff_key($query, array_flip($drop)));

        return $rest === '' && $base !== '' ? (string) $base : $base . '?' . $rest;
    };
    $items = [];
    $params = ['page'];
    foreach ((array) $filters as $filter) {
        $name = trim((string) ($filter['label'] ?? ''));
        $value = trim((string) ($filter['value'] ?? ''));
        if ($value === '') {
            continue;
        }
        $text = ($name !== '' ? $name . ': ' : '') . $value;
        $own = array_map('strval', (array) ($filter['param'] ?? []));
        $params = array_merge($params, $own);
        $items[] = ['text' => $text, 'href' => $filter['href'] ?? $link(array_merge($own, ['page']))];
    }
@endphp
@if ($items !== [])
    <nav {{ $attributes->merge(['class' => 'applied-filters']) }} aria-label="{{ $label ?? __('def.filters.applied') }}">
        <ul class="applied-filters__list">
            @foreach ($items as $item)
                <li><a class="chip chip--secondary chip--default applied-filters__chip" href="{{ $item['href'] }}" aria-label="{{ __('def.filters.remove', ['filter' => $item['text']]) }}"><span class="chip__label">{{ $item['text'] }}</span><span class="applied-filters__remove" aria-hidden="true"><x-icon path="tb.outline.x" /></span></a></li>
            @endforeach
            <li><a class="link applied-filters__reset" href="{{ $reset ?? $link($params) }}">{{ __('def.filters.reset') }}</a></li>
        </ul>
    </nav>
@endif
