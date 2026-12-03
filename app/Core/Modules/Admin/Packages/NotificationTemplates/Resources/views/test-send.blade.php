{{-- Test send of the language on screen, unsaved edits included. email-editor.js --}}
<details class="flute-more email-test" data-email-test-box>
    <summary class="flute-ui-button flute-ui-button--secondary">
        <x-icon path="sl.linear.plain" />
        <span class="flute-ui-button__label">{{ __('admin-emails.test.open') }}</span>
    </summary>
    <div class="flute-more__menu email-test__panel" role="dialog" popover="manual" aria-label="{{ __('admin-emails.test.title') }}">
        <label class="flute-field email-test__field">
            <span class="flute-field__label">{{ __('admin-emails.test.to') }}</span>
            <input class="flute-field__control" type="email" value="{{ $to }}" autocomplete="email" data-email-test-to>
        </label>
        <p class="email-test__hint">{{ __('admin-emails.test.hint') }}</p>
        <p class="email-test__error" data-email-test-error role="alert" hidden></p>
        <div class="email-test__actions">
            @if ($debug)
                <button type="button" class="flute-ui-button flute-ui-button--ghost flute-ui-button--small" data-email-as-sent hidden>
                    <span class="flute-ui-button__label">{{ __('admin-emails.test.show_as_sent') }}</span>
                </button>
            @endif
            <button type="button" class="flute-ui-button flute-ui-button--primary flute-ui-button--small" data-email-test>
                <span class="flute-ui-button__label">{{ __('admin-emails.test.send') }}</span>
            </button>
        </div>
    </div>
</details>
