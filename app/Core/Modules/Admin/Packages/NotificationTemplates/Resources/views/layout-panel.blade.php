<div
    class="email-panel"
    data-email-editor
    data-mode="layout"
    data-locale="{{ $locale }}"
    data-form="settings-email-layout-form"
    data-preview-url="{{ url('/admin/email-templates/preview') }}"
    data-failed="{{ __('admin-emails.preview.failed') }}"
>
    <label class="flute-field email-panel__card">
        <span class="flute-field__label">{{ __('admin-emails.layout.preview_key') }}</span>
        <select class="flute-field__control" data-select data-email-sample>
            @foreach ($samples as $key => $label)
                <option value="{{ $key }}">{{ $label }}</option>
            @endforeach
        </select>
    </label>

    @include('admin-emails::preview')
</div>
<script src="@at('Core/Modules/Admin/Packages/NotificationTemplates/Resources/assets/js/email-editor.js', true)" defer @nonce></script>
