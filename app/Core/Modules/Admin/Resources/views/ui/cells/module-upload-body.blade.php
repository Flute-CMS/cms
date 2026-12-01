@php
    $maxBytes = \Flute\Admin\Packages\Modules\Controllers\ModulesController::maxUploadBytes();
    $maxLabel = (int) round($maxBytes / 1048576) . ' MB';
    $t = static fn(string $key, array $p = []) => __('admin-modules.upload.' . $key, $p);
@endphp
{{-- Upload a module or theme archive. Behaviour: UI/Resources/assets/admin-archive-upload.js; fragments are parsed through a <template>, so no inline script. --}}
<form
    class="flute-archive-upload"
    id="flute-archive-upload"
    data-flute-archive-upload
    data-state="idle"
    data-endpoint="{{ url('/admin/modules/install') }}"
    data-activate-url="{{ url('/admin/modules') }}"
    data-max-bytes="{{ $maxBytes }}"
    data-max-label="{{ $maxLabel }}"
    data-reload="modules-table"
    data-i18n="{{ json_encode([
        'not_zip' => $t('errors.not_zip'),
        'too_large' => $t('errors.file_too_large', ['size' => $maxLabel]),
        'network' => $t('errors.network'),
        'server' => $t('errors.server'),
        'enable_failed' => $t('errors.enable_failed'),
        'enabled' => $t('done.enabled', ['name' => ':name']),
        'module_hint' => $t('done.module_hint'),
        'theme_hint' => $t('done.theme_hint'),
        'drop' => $t('drop'),
        'drop_release' => $t('drop_release'),
    ]) }}"
    enctype="multipart/form-data"
    novalidate
>
    <input type="hidden" name="_csrf_token" value="{{ csrf_token() }}">
    <input type="file" name="module_archive" accept=".zip,application/zip" class="flute-archive-upload__input" tabindex="-1" aria-hidden="true" data-archive-input>

    <button type="button" class="flute-archive-upload__drop" data-archive-pick data-archive-show="idle" aria-describedby="flute-archive-upload-hint">
        <x-icon path="sl.linear.upload" />
        <span class="flute-archive-upload__drop-title" data-archive-drop-title>{{ $t('drop') }}</span>
        <span class="flute-archive-upload__hint" id="flute-archive-upload-hint">{{ $t('hint', ['size' => $maxLabel]) }}</span>
    </button>

    <div class="flute-archive-upload__file" data-archive-show="selected busy error" hidden>
        <x-icon path="sl.linear.file" />
        <span class="flute-archive-upload__file-name" data-archive-name></span>
        <span class="flute-archive-upload__file-size" data-archive-size></span>
        <button type="button" class="flute-archive-upload__remove" data-archive-remove data-archive-show="selected error" aria-label="{{ $t('remove') }}" data-tooltip="{{ $t('remove') }}">
            <x-icon path="sl.linear.close-circle" />
        </button>
    </div>

    <p class="flute-archive-upload__field-error" data-archive-field-error role="alert" hidden></p>

    <ol class="flute-archive-upload__steps" data-archive-steps data-archive-show="error" aria-live="polite" hidden>
        @foreach(['upload', 'verify', 'install'] as $step)
            <li class="flute-archive-upload__step" data-step="{{ $step }}" data-step-state="pending">
                <span class="flute-archive-upload__mark" aria-hidden="true">
                    <span class="flute-archive-upload__mark-done"><x-icon path="sl.linear.check-circle" /></span>
                    <span class="flute-archive-upload__mark-failed"><x-icon path="sl.linear.danger-circle" /></span>
                </span>
                <span class="flute-archive-upload__step-label">{{ $t('steps.' . $step) }}</span>
                @if($step === 'upload')
                    <span class="flute-archive-upload__track" aria-hidden="true"><span data-archive-bar></span></span>
                    <span class="flute-archive-upload__percent" data-archive-percent></span>
                @endif
            </li>
        @endforeach
    </ol>

    <div class="flute-alert flute-alert--danger flute-archive-upload__error" role="alert" data-archive-show="error" hidden>
        <span class="flute-alert__icon"><x-icon path="sl.linear.danger-square" /></span>
        <div class="flute-alert__body">
            <p class="flute-alert__text" data-archive-error></p>
        </div>
    </div>

    <div class="flute-archive-upload__done" data-archive-show="done" role="status" hidden>
        <x-icon path="sl.linear.check-circle" />
        <div>
            <p class="flute-archive-upload__done-title" data-archive-done-title></p>
            <p class="flute-archive-upload__done-text" data-archive-done-text></p>
        </div>
    </div>
</form>

{{-- Lifted into the modal footer by the surface runtime; buttons reference the form via form=. --}}
<div class="flute-archive-upload__footer" data-surface-footer data-archive-footer>
    <button type="button" class="flute-ui-button flute-ui-button--secondary" data-flute-overlay-close data-archive-show="idle selected">
        {{ $t('cancel') }}
    </button>
    <button type="submit" form="flute-archive-upload" class="flute-ui-button flute-ui-button--primary" data-archive-submit data-archive-show="idle selected busy" disabled>
        <span class="flute-ui-button__label">{{ $t('submit') }}</span>
    </button>

    <button type="button" class="flute-ui-button flute-ui-button--secondary" data-archive-another data-archive-show="error" hidden>{{ $t('actions.another') }}</button>
    <a href="{{ url('/admin/logs') }}" class="flute-ui-button flute-ui-button--secondary" data-archive-logs hidden>{{ $t('actions.logs') }}</a>
    <a href="{{ \Flute\Core\ModulesManager\Exceptions\ModuleNeedsAdaptationException::docsUrl() }}" class="flute-ui-button flute-ui-button--secondary" target="_blank" rel="noopener noreferrer" data-archive-docs hidden>{{ __('admin-modules.legacy.how_to') }}</a>
    <button type="button" class="flute-ui-button flute-ui-button--primary" data-archive-retry data-archive-show="error" hidden>{{ $t('actions.retry') }}</button>
    <button type="button" class="flute-ui-button flute-ui-button--primary" data-archive-replace hidden>{{ $t('actions.replace') }}</button>

    <button type="button" class="flute-ui-button flute-ui-button--secondary" data-flute-overlay-close data-archive-show="done" hidden>{{ $t('done_close') }}</button>
    <a href="#" class="flute-ui-button flute-ui-button--secondary" data-archive-settings hidden>{{ $t('actions.settings') }}</a>
    <a href="#" class="flute-ui-button flute-ui-button--secondary" data-archive-open-module hidden>{{ $t('actions.open_module') }}</a>
    <button type="button" class="flute-ui-button flute-ui-button--primary" data-archive-enable hidden>{{ $t('actions.enable') }}</button>
    <a href="{{ url('/admin/themes') }}" class="flute-ui-button flute-ui-button--primary" data-archive-open-themes hidden>{{ $t('actions.open_themes') }}</a>
</div>
