@php($sample = user()->getCurrentUser()?->name ?? 'Flute')
<div class="nick-preview" data-nick-preview data-fonts="{{ json_encode($fonts) }}">
    <span class="nick-preview__label">{{ __('admin-avatar-frames.fields.preview.label') }}</span>
    <div class="nick-preview__stages">
        @foreach (['dark', 'light'] as $theme)
            <div class="nick-preview__stage nick-preview__stage--{{ $theme }}">
                <span class="nick-preview__name" data-nick-preview-host data-sample="{{ $sample }}"></span>
            </div>
        @endforeach
    </div>
    <small class="nick-preview__hint">{{ __('admin-avatar-frames.fields.preview.hint') }}</small>
</div>
