@php
    $groups = $groups ?? [];
@endphp
<div class="flute-field cond" data-flute-conditions data-cond-named="{{ implode(',', $namedKinds) }}">
    <div class="cond__head">
        <span class="flute-field__label">{{ __('admin-redirects.fields.conditions.label') }}</span>
        <small class="flute-field__help">{{ __('admin-redirects.conditions.help') }}</small>
    </div>

    <div class="cond__groups" data-cond-groups @if($groups === []) hidden @endif>
        @foreach($groups as $g => $rows)
            @include('admin-redirects::conditions.group', [
                'tpl' => false,
                'g' => $g,
                'rows' => $rows,
                'kinds' => $kinds,
                'operators' => $operators,
                'namedKinds' => $namedKinds,
            ])
        @endforeach
    </div>

    <p class="cond__empty" data-cond-empty @if($groups !== []) hidden @endif>
        {{ __('admin-redirects.conditions.empty') }}
    </p>

    <button type="button" class="cond-btn cond-btn--add-group" data-cond-add-group>
        <x-icon path="sl.linear.add-square" />
        {{ __('admin-redirects.buttons.add_condition_group') }}
    </button>

    <template data-cond-group-template>
        @include('admin-redirects::conditions.group', [
            'tpl' => true,
            'g' => 0,
            'rows' => [null],
            'kinds' => $kinds,
            'operators' => $operators,
            'namedKinds' => $namedKinds,
        ])
    </template>

    <template data-cond-row-template>
        @include('admin-redirects::conditions.row', [
            'tpl' => true,
            'g' => 0,
            'c' => 0,
            'cond' => null,
            'kinds' => $kinds,
            'operators' => $operators,
            'namedKinds' => $namedKinds,
        ])
    </template>
</div>
