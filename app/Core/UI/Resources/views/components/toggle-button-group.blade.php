@props(['name' => '', 'selectionMode' => 'single', 'orientation' => 'horizontal', 'detached' => false, 'fullWidth' => false, 'required' => false, 'disabled' => false, 'size' => null])
@php
    $classes = trim('toggle-button-group toggle-button-group--' . ($orientation === 'vertical' ? 'vertical' : 'horizontal') . ($detached ? ' toggle-button-group--detached' : '') . ($fullWidth ? ' toggle-button-group--full-width' : ''));
    $groupSize = in_array($size, ['sm', 'md', 'lg'], true) ? $size : null;
@endphp
{{-- Value carrier trails the group: as a child it steals :last-child and squares the trailing edge. --}}
<div {{ $attributes->merge(['class' => $classes]) }} role="group" data-ui-toggle-group data-name="{{ $name }}" data-selection-mode="{{ $selectionMode === 'multiple' ? 'multiple' : 'single' }}" data-required="{{ filter_var($required, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false' }}"@if($groupSize) data-size="{{ $groupSize }}"@endif @if(filter_var($disabled, FILTER_VALIDATE_BOOLEAN)) data-disabled="true" @endif>{{ $slot }}</div>@if($name !== '')<span data-toggle-group-values hidden></span>@endif
