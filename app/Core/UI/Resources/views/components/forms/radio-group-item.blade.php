@props(['value', 'label', 'small' => null, 'icon' => null, 'checked' => false, 'disabled' => false, 'invalid' => false, 'error' => null])
@aware(['name'])
@php
    // Text, escaped or not, prints escaped once; a slot stays markup.
    $plain = static fn ($text) => $text instanceof \Illuminate\Contracts\Support\Htmlable ? $text : htmlspecialchars_decode((string) $text, ENT_QUOTES);
@endphp
{{-- Vendor: description/error are direct children of `.radio` (`>`); selection is attribute presence — never data-selected="false". --}}
<label {{ $attributes->merge(['class' => 'radio']) }} data-slot="radio" data-ui @if($checked) data-selected="true" @endif @if($disabled) data-disabled="true" @endif @if($invalid || $error) data-invalid="true" @endif>
<input type="radio" name="{{ $name }}" value="{{ $value }}" @checked($checked) @disabled($disabled) @if($invalid || $error) aria-invalid="true" @endif>
<span class="radio__content" data-slot="radio-content">
<span class="radio__control"><span class="radio__indicator"></span></span>
<span class="label" data-slot="label">{{ $plain($label) }}</span>
</span>
@if($small)<span class="description" data-slot="description">{{ $plain($small) }}</span>@endif
{{-- No data-field-error: name-keyed first-match would steal group errors. --}}
@if($error)<span class="field-error" data-slot="field-error" role="alert" aria-live="polite">{{ $error }}</span>@endif
</label>
