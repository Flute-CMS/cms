@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $name     = (string) $component->getProp('name', $component->getId());
    $label    = $component->getProp('label');
    $help     = $component->getProp('help');
    $selected = array_map('strval', (array) $component->getProp('value', $component->getProp('default', [])));
    $options  = (array) $component->getProp('options', []);
    $icons    = (array) $component->getProp('icons', []);
    $images   = (array) $component->getProp('images', []);
    $emoji    = (string) $component->getProp('emoji', '');
    $required = (bool) $component->getProp('required', false);
    $checklist = (bool) $component->getProp('checklist', false);
    $groups   = (array) $component->getProp('groups', []);
    $loose    = array_diff_key($options, array_flip(array_map('strval', array_merge([], ...array_values($groups)))));
    if ($groups !== [] && $loose !== []) {
        $groups[(string) __('def.checklist.ungrouped')] = array_keys($loose);
        $loose = [];
    }
    $large    = count($options) > \Flute\Core\Surfaces\Values\Field::CHECKLIST_COMPACT;
    // Sentence-long options read in order down one column, not across a grid.
    $long     = $options !== [] && max(array_map(static fn ($text) => mb_strlen((string) __((string) $text)), $options)) > 40;
    $of       = (string) __('def.checklist.count');
    $count    = static fn (array $keys): string => strtr($of, [
        ':count' => (string) count(array_intersect(array_map('strval', $keys), $selected)),
        ':total' => (string) count($keys),
    ]);
@endphp
<div class="flute-field flute-field--chips" data-field="{{ $name }}">
    @if($label)
        <span class="flute-field__label" id="field-{{ $name }}-label">
            {{ __($label) }}
            @if($required)<span class="flute-field__required" aria-hidden="true">*</span>@endif
        </span>
    @endif
    {{-- Nothing checked posts nothing; the sentinel lets the handler clear to []. --}}
    <input type="hidden" name="{{ $name }}__present" value="1">
    @if ($checklist)
        <div @class(['flute-field__checklist', 'flute-field__checklist--long' => $long]) role="group" data-checklist data-count-template="{{ $of }}" @if($label) aria-labelledby="field-{{ $name }}-label" @endif>
            @if ($large)
                <div class="flute-field__checklist-bar">
                    <input type="search" class="flute-field__control" data-check-search placeholder="{{ __('def.checklist.search') }}" aria-label="{{ __('def.checklist.search') }}">
                    <div class="flute-field__checklist-tools">
                        <span class="flute-field__checklist-count" data-check-picked>{{ $count(array_keys($options)) }}</span>
                        <span class="flute-field__checklist-bulks">
                            <button type="button" class="flute-field__checklist-bulk" data-check-bulk="all">{{ __('def.checklist.all') }}</button>
                            <button type="button" class="flute-field__checklist-bulk" data-check-bulk="none">{{ __('def.checklist.none') }}</button>
                        </span>
                    </div>
                </div>
            @endif
            <div @class(['flute-field__checklist-list', 'flute-field__checklist-list--scroll' => $large])>
                @foreach ($groups as $heading => $values)
                    <div class="flute-field__checklist-section" data-check-section @if (!$large) data-open @endif>
                        <div class="flute-field__checklist-head">
                            <label class="flute-field__checkbox">
                                <input type="checkbox" class="flute-field__control flute-field__control--checkbox" data-check-all
                                    @checked(array_diff(array_map('strval', $values), $selected) === [])>
                                <span class="flute-field__label">{{ $heading }}</span>
                            </label>
                            @if ($large)
                                <button type="button" class="flute-field__checklist-toggle" data-check-toggle aria-expanded="false" aria-label="{{ __('def.checklist.expand', ['name' => $heading]) }}">
                                    <span class="flute-field__checklist-count" data-check-count>{{ $count($values) }}</span>
                                    <x-icon path="sl.linear.alt-arrow-down" />
                                </button>
                            @else
                                <span class="flute-field__checklist-count" data-check-count>{{ $count($values) }}</span>
                            @endif
                        </div>
                        <div class="flute-field__checklist-items">
                            <div class="flute-field__checklist-inner">
                                @foreach ($values as $value)
                                    @include('admin::ui.schema.partials.checklist-box', ['value' => $value, 'option' => $options[$value] ?? $value])
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endforeach
                @foreach ($loose as $value => $option)
                    @include('admin::ui.schema.partials.checklist-box')
                @endforeach
                <p class="flute-field__checklist-empty" data-check-empty hidden>{{ __('def.checklist.nothing') }}</p>
            </div>
        </div>
    @else
    <div class="flute-chips" role="group" @if($label) aria-labelledby="field-{{ $name }}-label" @endif @if($emoji !== '') data-chips-emoji="{{ $name }}" @endif>
        @foreach ($options as $value => $option)
            <label class="flute-chips__chip {{ empty($icons[$value]) && $emoji !== '' ? 'flute-chips__chip--emoji' : '' }}">
                <input type="checkbox" class="flute-chips__input" name="{{ $name }}[]" value="{{ $value }}"
                    @checked(in_array((string) $value, $selected, true))>
                @php $glyphOnly = !empty($images[$value]) && \Flute\Core\Discussion\Reactions::emojiOf((string) $value) !== null; @endphp
                @if (!empty($images[$value]))
                    <img class="flute-chips__img" src="{{ $images[$value] }}" alt="{{ $glyphOnly ? __((string) $option) : '' }}" width="20" height="20" loading="lazy" decoding="async">
                @elseif (!empty($icons[$value]))
                    <x-icon path="{{ $icons[$value] }}" />
                @endif
                @unless ($glyphOnly)<span>{{ __((string) $option) }}</span>@endunless
            </label>
        @endforeach
        @if ($emoji !== '')
            <input type="text" class="flute-chips__add" data-chips-add maxlength="16" autocomplete="off"
                placeholder="{{ __($emoji) }}" aria-label="{{ __($emoji) }}">
        @endif
    </div>
    @endif
    @if($help)
        <small class="flute-field__help">{!! __($help) !!}</small>
    @endif
    <p class="flute-field__error" data-field-error="{{ $name }}" hidden></p>
</div>
