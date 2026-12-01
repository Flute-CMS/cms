<div id="{{ $id }}" class="editor__preview" aria-live="polite">
    @if ($html === '')
        <p class="editor__empty">@t('editor.kit.preview_empty')</p>
    @else
        <x-typography-prose>{!! $html !!}</x-typography-prose>
    @endif
</div>
