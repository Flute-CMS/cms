@php
    $tpl = $tpl ?? false;
    $g = $g ?? 0;
    $rows = $rows ?? [null];
@endphp
<div class="cond-group" data-cond-group data-or="{{ __('admin-redirects.conditions.or') }}">
    {{-- Caption shows only for groups with 2+ rows (the CSS hides it otherwise). --}}
    <span class="cond-group__title">{{ __('admin-redirects.conditions.group_title') }}</span>

    <div class="cond-group__rows" data-cond-rows>
        @foreach($rows as $c => $cond)
            @include('admin-redirects::conditions.row', [
                'tpl' => $tpl,
                'g' => $g,
                'c' => $c,
                'cond' => $cond,
                'kinds' => $kinds,
                'operators' => $operators,
                'namedKinds' => $namedKinds,
            ])
        @endforeach
    </div>

    <div class="cond-group__foot">
        <button type="button" class="cond-btn" data-cond-add-row>
            <x-icon path="sl.linear.add-circle" />
            {{ __('admin-redirects.buttons.add_condition') }}
        </button>
        <button
            type="button"
            class="cond-group__drop"
            data-cond-remove-group
            aria-label="{{ __('admin-redirects.buttons.remove_group') }}"
            data-tooltip="{{ __('admin-redirects.buttons.remove_group') }}"
        >
            <x-icon path="sl.linear.trash-bin-minimalistic" />
        </button>
    </div>
</div>
