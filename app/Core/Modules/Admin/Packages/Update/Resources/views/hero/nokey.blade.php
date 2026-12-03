@php
    /**
     * A site that is not connected gets no module updates, which would read as "up to date".
     *
     * @var string $version
     */
    use Flute\Admin\Packages\MainSettings\Surfaces\FluteKeySurface;
@endphp
<h2 class="up-hero__title up-hero__title--sm">
    <x-icon path="sl.linear.key" class="up-hero__glyph" />
    {{ __('admin-update.nokey.title') }}
</h2>
<p class="up-hero__text">{{ __('admin-update.nokey.text', ['version' => $version]) }}</p>
<ul class="up-hero__unlocks">
    <li>{{ __('admin-update.nokey.unlock_notify') }}</li>
    <li>{{ __('admin-update.nokey.unlock_install') }}</li>
    <li>{{ __('admin-update.nokey.unlock_market') }}</li>
</ul>
<div class="up-hero__actions">
    <button
        type="button"
        class="flute-ui-button flute-ui-button--primary"
        data-flute-surface-open="{{ FluteKeySurface::ID }}"
        data-surface-params='@json(['type' => 'modal'])'
    >
        <span class="flute-ui-button__label">{{ __('admin-main-settings.flute_key.banner_action') }}</span>
    </button>
</div>
