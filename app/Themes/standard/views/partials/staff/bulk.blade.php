{{-- hx-disinherit: a form opened from here must not take the list's own swap rules. --}}
{{-- $bulk: every selectable action by id; the script keeps the ones common to the picked rows. --}}
@php($surface = \Flute\Core\Moderation\Inbox::ACTIONS_SURFACE)
<div class="staff__bulk" data-staff-bulkbar="{{ __('staff.bulk.selected', ['count' => ':count']) }}" role="region" aria-label="{{ __('staff.bulk.select') }}" hx-disinherit="*" hidden>
    <p class="staff__bulk-head">
        <span class="staff__bulk-count" data-staff-bulk-count aria-live="polite"></span>
        <button type="button" class="staff__quiet" data-staff-bulk-clear>@t('staff.bulk.clear')</button>
    </p>
    @foreach ($bulk as $action)
        <span class="staff__bulk-action" data-staff-bulk-action="{{ $action->id }}">
            @include('ui::partials.quick-action', ['class' => 'button button--sm button--tertiary', 'role' => null, 'params' => ['source' => $picking->key()]])
        </span>
    @endforeach
    @if (count($bulk) > 2)
        <span class="staff__bulk-action" data-staff-bulk-rest hidden>
            <x-dropdown id="staff-bulk-more" :label="__('staff.more')" placement="top-end" class="button--sm button--ghost">
                @foreach ($bulk as $action)
                    <span class="staff__bulk-action staff__bulk-action--menu" data-staff-bulk-action="{{ $action->id }}" data-staff-bulk-more>
                        @include('ui::partials.quick-action', ['class' => 'menu-item menu-item--default', 'role' => 'menuitem', 'params' => ['source' => $picking->key()]])
                    </span>
                @endforeach
            </x-dropdown>
        </span>
    @endif
</div>
