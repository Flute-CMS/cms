{{-- An icon chosen with the site's icon picker; the form gets the key (`sl.linear.folder`) under `name`. --}}
@props(['name', 'value' => '', 'id' => null, 'packs' => []])
<span {{ $attributes->merge(['class' => 'icon-field']) }} data-icon-field data-icon-packs="{{ json_encode(array_values((array) $packs)) }}">
    <input type="hidden" name="{{ $name }}" value="{{ $value }}" data-icon-field-value>
    <button type="button" class="icon-field__pick" @if ($id) id="{{ $id }}" @endif aria-haspopup="dialog" data-icon-field-open>
        <span class="icon-field__preview" aria-hidden="true" data-icon-field-preview>@if ((string) $value !== '')<x-icon :path="$value" />@endif</span>
        <span>{{ __('def.select_icon') }}</span>
    </button>
    {{-- Inside the flex box: the hidden tags would otherwise leave an empty line under the field. --}}
    @include('ui::partials.icon-picker')
    @once('flute-icon-field')
        @at('Core/UI/Resources/assets/kit/icon-field.js')
    @endonce
</span>
