@php($late = $overdue[$one->key()] ?? 0)
<a class="staff__view" href="{{ $to(['view' => 'queue', 'source' => $one->key()], []) }}" @if ($one === $source) aria-current="page" @endif>
    <x-icon :path="$icon" aria-hidden="true" />
    <span class="staff__view-label">{{ __($one->label()) }}</span>
    @if ($late > 0)
        <span class="staff__dot" role="img" data-tooltip="{{ __('staff.overdue_count', ['count' => $late]) }}"
            aria-label="{{ __('staff.overdue_count', ['count' => $late]) }}"></span>
    @endif
    <span class="staff__count" data-staff-count="{{ $one->key() }}" @if (($counts[$one->key()] ?? 0) === 0) hidden @endif>{{ $counts[$one->key()] ?? 0 }}</span>
</a>
