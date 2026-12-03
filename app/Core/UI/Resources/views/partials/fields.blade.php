@foreach ($fields as $field)
    @php
        /** @var \Flute\Core\Surfaces\Values\Field $field */
        $defaults = array_column($fields, 'value', 'name');
        $asked = $field->asked(array_map(static fn ($value) => is_scalar($value) ? (string) $value : '', $defaults));
    @endphp
    @if ($field->showIf !== [])
        <div class="fields-stack__field" data-field-if="{{ json_encode($field->showIf) }}" @if (!$asked) hidden @endif>
    @endif
    @if ($field->type === \Flute\Core\Surfaces\Values\Field::TOGGLE)
        <x-fields.toggle :name="$field->name" :id="$idPrefix . $field->name" :label="__($field->label)"
            :description="$field->description !== '' ? __($field->description) : null" :checked="(bool) $field->value" />
        <x-field-error :field="$field->name" />
    @elseif ($field->type === \Flute\Core\Surfaces\Values\Field::SELECT)
        <x-fields.select :name="$field->name" :id="$idPrefix . $field->name" :label="__($field->label)" :options="$field->options"
            :groups="$field->groups" :value="(string) $field->value" :allowEmpty="!$field->required" :required="$field->required" :fullWidth="true"
            :description="$field->description !== '' ? __($field->description) : null" />
        <x-field-error :field="$field->name" />
    @elseif ($field->type === \Flute\Core\Surfaces\Values\Field::MULTI && count($field->options) <= \Flute\Core\Surfaces\Values\Field::CHECKLIST_MAX)
        <x-checklist :name="$field->name" :label="__($field->label)" :options="array_map(static fn ($text) => __($text), $field->options)"
            :value="(array) $field->value" :groups="$field->groups" :required="$field->required"
            :description="$field->description !== '' ? __($field->description) : null" />
        <x-field-error :field="$field->name" />
    @elseif ($field->type === \Flute\Core\Surfaces\Values\Field::MULTI)
        <x-fields.select :name="$field->name . '[]'" :id="$idPrefix . $field->name" :label="__($field->label)" :options="$field->options"
            :value="array_map('strval', (array) $field->value)" multiple :required="$field->required" :fullWidth="true"
            :description="$field->description !== '' ? __($field->description) : null" />
        <x-field-error :field="$field->name" />
    @elseif ($field->type === \Flute\Core\Surfaces\Values\Field::SEGMENT)
        <div class="fields-stack__field">
            <x-label :id="$idPrefix . $field->name . '-label'" :required="$field->required">{{ __($field->label) }}</x-label>
            <x-scroll-shadow orientation="horizontal" hideScrollbar class="fields-stack__segment">
                <x-fields.button-group :name="$field->name" :options="array_map(static fn ($label) => __($label), $field->options)"
                    :value="(string) $field->value" :required="$field->required" aria-labelledby="{{ $idPrefix . $field->name }}-label" />
            </x-scroll-shadow>
            @if ($field->description !== '')<x-description>{{ __($field->description) }}</x-description>@endif
            <x-field-error :field="$field->name" />
        </div>
    @elseif ($field->type === \Flute\Core\Surfaces\Values\Field::DURATION)
        <x-duration-field :name="$field->name" :id="$idPrefix . $field->name" :label="__($field->label)" :value="$field->value"
            :presets="array_values(array_filter(array_keys($field->options)))" :forever="array_key_exists(0, $field->options)" :max="(int) $field->max"
            :required="$field->required" :description="$field->description !== '' ? __($field->description) : null" />
    @elseif ($field->type === \Flute\Core\Surfaces\Values\Field::DATE)
        <x-date-picker :calendar="true" :name="$field->name" :label="__($field->label)" :value="(string) $field->value" :required="$field->required"
            :description="$field->description !== '' ? __($field->description) : null" />
        <x-field-error :field="$field->name" />
    @elseif ($field->type === \Flute\Core\Surfaces\Values\Field::TEXTAREA)
        <div class="fields-stack__field">
            <x-label :for="$idPrefix . $field->name" :required="$field->required">{{ __($field->label) }}</x-label>
            <x-fields.textarea :name="$field->name" :id="$idPrefix . $field->name" :value="(string) $field->value" :fullWidth="true"
                :required="$field->required" :mentions="$field->mentions" />
            @if ($field->description !== '')<x-description>{{ __($field->description) }}</x-description>@endif
        </div>
    @else
        <x-textfield :name="$field->name" :id="$idPrefix . $field->name" :label="__($field->label)" :value="(string) $field->value"
            :type="$field->type === \Flute\Core\Surfaces\Values\Field::NUMBER ? 'number' : 'text'" :required="$field->required"
            :maxlength="$field->maxLength()" :min="$field->type === \Flute\Core\Surfaces\Values\Field::NUMBER ? $field->min : null"
            :max="$field->type === \Flute\Core\Surfaces\Values\Field::NUMBER ? $field->max : null"
            :placeholder="$field->type !== \Flute\Core\Surfaces\Values\Field::NUMBER ? null : ($field->min !== null && $field->max !== null ? __('def.number_range', ['min' => $field->min, 'max' => $field->max]) : __('def.number_hint'))"
            :description="$field->description !== '' ? __($field->description) : null" :fullWidth="true" />
    @endif
    @if ($field->showIf !== [])
        </div>
    @endif
@endforeach
