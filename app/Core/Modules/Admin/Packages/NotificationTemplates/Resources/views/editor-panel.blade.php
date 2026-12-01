<div
    class="email-panel"
    data-email-editor
    data-mode="template"
    data-key="{{ $key }}"
    data-form="email-template-form"
    data-locales='@json($locales)'
    data-preview-url="{{ url('/admin/email-templates/preview') }}"
    data-test-url="{{ url('/admin/email-templates/test') }}"
    data-failed="{{ __('admin-emails.preview.failed') }}"
>
    @include('admin-emails::preview')
</div>
<script src="@at('Core/Modules/Admin/Packages/NotificationTemplates/Resources/assets/js/email-editor.js', true)" defer @nonce></script>
<script src="@at('Core/Modules/Admin/Packages/NotificationTemplates/Resources/assets/js/email-body-mode.js', true)" defer @nonce></script>
