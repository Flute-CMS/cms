<section class="flute-settings-group flute-settings-mailtest">
    <div class="flute-settings-mailtest__row">
        <div class="flute-settings-mailtest__text">
            <span class="flute-settings-mailtest__title">{{ __('admin-main-settings.mail_test.title') }}</span>
            <span class="flute-settings-mailtest__hint">
                @if($email !== '')
                    {{ __('admin-main-settings.mail_test.hint', ['email' => $email]) }}
                @else
                    {{ __('admin-main-settings.mail_test.no_email') }}
                @endif
            </span>
        </div>
        <button type="button" class="flute-ui-button flute-ui-button--secondary" data-flute-action="sendTestEmail" @if($email === '') disabled @endif>
            <x-icon path="sl.linear.plain-2" />
            <span class="flute-ui-button__label">{{ __('admin-main-settings.mail_test.button') }}</span>
        </button>
    </div>
</section>
