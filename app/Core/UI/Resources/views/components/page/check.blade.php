@props(['name' => '', 'value' => '1', 'checked' => false])
@php($checked = filter_var($checked, FILTER_VALIDATE_BOOLEAN))
{{-- The word and its icon come in the slot: a component nested here would inherit the input's attributes. --}}
<label class="page-chip page-chip--check"><input type="checkbox" name="{{ $name }}" value="{{ $value }}" @checked($checked) {{ $attributes->merge(['class' => 'page-chip__input']) }}>{{ $slot }}</label>
