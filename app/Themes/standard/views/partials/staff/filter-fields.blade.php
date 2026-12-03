@foreach ($filters as $filter)
    @php
        $labels = ($filter->default === null ? ['' => __('staff.tools.any')] : []) + array_map(static fn ($label) => __($label), $filter->options);
        $value = (string) $filter->accept($chosen[$filter->key] ?? null);
        $grouped = count($labels) <= 3 && mb_strlen(implode('', $labels)) <= 24;
        // A select carries no caption beside it, so its "all" option names the filter.
        if (!$grouped && isset($labels[''])) {
            $labels[''] = __('staff.tools.any_of', ['filter' => __($filter->label)]);
        }
    @endphp
    @if ($filter->type === \Flute\Core\Moderation\Values\InboxFilter::TOGGLE)
        <x-toggle-button name="f[{{ $filter->key }}]" value="1" size="sm" :selected="$value !== ''">{{ __($filter->label) }}</x-toggle-button>
    @else
        <div class="staff-filter__field" @if (!$grouped) title="{{ __($filter->label) }}" @endif>
            <span @class(['staff__subheading', 'staff__sr' => !$grouped]) id="staff-f-{{ $filter->key }}-label">{{ __($filter->label) }}</span>
            @if ($grouped)
                <x-fields.button-group name="f[{{ $filter->key }}]" :options="$labels" :value="$value" size="sm" required
                    aria-labelledby="staff-f-{{ $filter->key }}-label" />
            @else
                <x-fields.select name="f[{{ $filter->key }}]" id="staff-f-{{ $filter->key }}" aria-labelledby="staff-f-{{ $filter->key }}-label"
                    :options="$labels" :value="$value" :searchable="false" />
            @endif
        </div>
    @endif
@endforeach
