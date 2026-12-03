{{-- The picker's preview card beside the left panel: the highlighted block rendered with its starter content (studio-palette-preview.js). --}}
<div class="studio-palette-card" data-studio-palette-card aria-hidden="true">
    <div class="studio-palette-card__view" data-studio-palette-view>
        <div class="studio-palette-card__none">
            <span class="studio-palette-card__glyph"></span>
            <span>{{ __('studio-editor.palette.preview_none') }}</span>
        </div>
    </div>
    <div class="studio-palette-card__foot">
        <div class="studio-palette-card__names">
            <p class="studio-palette-card__label"></p>
            <p class="studio-palette-card__hint"></p>
        </div>
        <x-button type="primary" size="sm" tabindex="-1" data-studio-palette-add>
            <x-icon path="tb.outline.plus" />
            {{ __('studio-editor.palette.add') }}
        </x-button>
    </div>
</div>
