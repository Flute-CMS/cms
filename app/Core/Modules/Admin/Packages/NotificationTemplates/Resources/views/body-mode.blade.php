<div
    class="email-mode"
    data-email-mode="{{ $locale }}"
    data-help-text="{{ __('admin-emails.editor.body_help') }}"
    data-help-html="{{ __('admin-emails.editor.body_help_html') }}"
    data-confirm-text="{{ __('admin-emails.editor.to_text_confirm') }}"
    data-default-text="{{ $default }}"
>
    <label class="email-mode__label" for="field-body_{{ $locale }}">{{ __('admin-emails.editor.body') }}</label>
    <x-fields.buttongroup name="_email_mode_{{ $locale }}" size="small" :value="$mode" :options="[
        'text' => ['label' => __('admin-emails.editor.mode_text')],
        'html' => ['label' => __('admin-emails.editor.mode_html')],
    ]" />
</div>
