@php
    /**
     * @var array{id: string, name: string, lang: string, uploadUrl: string} $block
     * @var bool $none no pack exists yet
     */
    $lang = $block['lang'];
@endphp
<div
    class="flute-iconpack-upload"
    data-iconpack-zone
    data-upload-url="{{ $block['uploadUrl'] }}"
    data-iconpack-reload="{{ $block['id'] }}"
    data-iconpack-field="{{ $block['name'] }}"
    data-success-text="{{ __($lang . '.success') }}"
>
    <input type="file" accept=".zip" data-iconpack-input hidden>
    <span class="flute-iconpack-upload__meta">
        <strong>{{ __($lang . ($none ? '.empty' : '.dropzone')) }}</strong>
        <span data-iconpack-status>{{ __($lang . '.hint') }}</span>
    </span>
    <button type="button" class="flute-ui-button flute-ui-button--secondary" data-iconpack-pick>
        <x-icon path="sl.linear.upload" />
        <span>{{ __($lang . '.button') }}</span>
    </button>
</div>
