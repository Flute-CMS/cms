@php
    // list<array{label: string, surface?: string, params?: array<string, mixed>, wire?: array, post?: string, href?: string, confirm?: string, lead?: bool, danger?: bool}>
    $items = array_values(array_filter((array) $value, 'is_array'));
    $menu = [];
    foreach ($items as $item) {
        if (empty($item['lead'])) {
            $menu[] = array_intersect_key($item, array_flip(['label', 'danger', 'wire', 'post', 'form', 'fields', 'href', 'confirm', 'icon']))
                + (isset($item['surface'])
                    ? ['data' => ['flute-surface-open' => $item['surface'], 'surface-params' => json_encode($item['params'] ?? [])]]
                    : []);
        }
    }
@endphp
<span class="flute-table__row-menu">
    @foreach ($items as $item)
        @if (!empty($item['lead']))
            <button type="button" class="flute-ui-button flute-ui-button--secondary flute-ui-button--sm"
                data-flute-surface-open="{{ $item['surface'] }}" data-surface-params='@json($item['params'] ?? [])'>
                <span class="flute-ui-button__label">{{ __($item['label']) }}</span>
            </button>
        @endif
    @endforeach
    <x-admin::more-menu :items="$menu" :quiet="true" />
</span>
