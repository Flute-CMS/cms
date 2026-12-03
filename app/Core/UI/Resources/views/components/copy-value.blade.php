@props(['value' => ''])
@php($value = trim((string) $value))
@if ($value !== '')
    <button type="button" {{ $attributes->merge(['class' => 'copy-value', 'title' => __('def.copy')]) }} data-copy-value="{{ $value }}" data-copied-label="{{ __('def.copied') }}"><span class="copy-value__text">{{ trim((string) $slot) !== '' ? $slot : $value }}</span><span class="copy-value__icon" aria-hidden="true"><x-icon path="sl.linear.copy" /></span><span class="copy-value__icon copy-value__icon--done" aria-hidden="true"><x-icon path="sl.linear.unread" /></span><span class="copy-value__status" role="status"></span></button>
@endif
