@props(['name', 'label' => null, 'options' => [], 'value' => [], 'groups' => [], 'required' => false, 'description' => null])
@php
    $checked = array_map('strval', (array) $value);
    $parts = $groups;
    $loose = array_diff_key($options, array_flip(array_map('strval', array_merge([], ...array_values($groups)))));
    if ($parts !== [] && $loose !== []) {
        $parts[(string) __('def.checklist.ungrouped')] = array_keys($loose);
        $loose = [];
    }
    $large = count($options) > \Flute\Core\Surfaces\Values\Field::CHECKLIST_COMPACT;
    // Sentence-long options read in order down one column, not across a grid.
    $long = $options !== [] && max(array_map(static fn ($text) => mb_strlen((string) $text), $options)) > 40;
    $of = (string) __('def.checklist.count');
    $count = static fn (array $keys): string => strtr($of, [
        ':count' => (string) count(array_intersect(array_map('strval', $keys), $checked)),
        ':total' => (string) count($keys),
    ]);
@endphp
<x-checkbox-group :name="$name" :label="$label" :required="$required" :description="$description"
    :class="$long ? 'checklist checklist--long' : 'checklist'" data-checklist data-count-template="{{ $of }}">
    @if ($large)
        <div class="checklist__bar">
            <x-search-field data-check-search :placeholder="__('def.checklist.search')" :aria-label="__('def.checklist.search')" fullWidth />
            <span class="checklist__picked" data-check-picked>{{ $count(array_keys($options)) }}</span>
            <button type="button" class="checklist__bulk" data-check-bulk="all">{{ __('def.checklist.all') }}</button>
            <button type="button" class="checklist__bulk" data-check-bulk="none">{{ __('def.checklist.none') }}</button>
        </div>
    @endif
    <div @class(['checklist__list', 'checklist__list--scroll' => $large])>
        @foreach ($parts as $heading => $keys)
            <div class="checklist__section" data-check-section @if (!$large) data-open @endif>
                <div class="checklist__head">
                    <x-checkbox :label="$heading" data-check-all :checked="array_diff(array_map('strval', $keys), $checked) === []" />
                    @if ($large)
                        <button type="button" class="checklist__toggle" data-check-toggle aria-expanded="false" aria-label="{{ __('def.checklist.expand', ['name' => $heading]) }}">
                            <span class="checklist__count" data-check-count>{{ $count($keys) }}</span>
                            <x-icon path="sl.linear.alt-arrow-down" />
                        </button>
                    @else
                        <span class="checklist__count" data-check-count>{{ $count($keys) }}</span>
                    @endif
                </div>
                <div class="checklist__items">
                    <div class="checklist__items-inner">
                        @foreach ($keys as $key)
                            <x-checkbox :name="$name . '[]'" :value="(string) $key" :label="__($options[$key] ?? (string) $key)" :checked="in_array((string) $key, $checked, true)" />
                        @endforeach
                    </div>
                </div>
            </div>
        @endforeach
        @foreach ($loose as $key => $text)
            <x-checkbox :name="$name . '[]'" :value="(string) $key" :label="__($text)" :checked="in_array((string) $key, $checked, true)" />
        @endforeach
        <p class="checklist__empty" data-check-empty hidden>{{ __('def.checklist.nothing') }}</p>
    </div>
</x-checkbox-group>
