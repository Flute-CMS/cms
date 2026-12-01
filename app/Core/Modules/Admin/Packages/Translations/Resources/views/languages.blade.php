<div class="flute-language-bar" data-language-bar data-text="{{ json_encode([
    'count' => __('admin-translations.languages.count'),
    'confirm' => __('admin-translations.languages.draft.confirm'),
    'working' => __('admin-translations.languages.draft.working'),
    'stopped' => __('admin-translations.languages.draft.stopped'),
    'done' => __('admin-translations.languages.draft.done'),
    'left' => __('admin-translations.languages.draft.left'),
    'failed' => __('admin.i18n.ai_failed'),
    'unreadable' => __('admin-translations.languages.import.unreadable'),
], JSON_UNESCAPED_UNICODE) }}" data-csrf="{{ csrf_token() }}">
    <input type="file" accept=".csv,text/csv" hidden data-language-file aria-label="{{ __('admin-translations.languages.menu.import') }}">
    <div class="flute-language-bar__run" data-language-run hidden>
        <span role="status" aria-live="polite" data-language-status></span>
        <button type="button" class="flute-ui-button flute-ui-button--secondary" data-language-stop>{{ __('admin-translations.ai.cancel') }}</button>
    </div>
</div>
@bundle(['Core/Modules/Admin/Packages/Translations/Resources/assets/js/languages.js'], 'js')
