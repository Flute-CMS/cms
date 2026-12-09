<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Services\Settings;

use Flute\Admin\UI\Settings\SettingsSection;

final class BrandingSection extends SectionProvider
{
    private const UPLOAD_SIZES = [1 => 'mb', 2 => 'mb', 5 => 'mb', 10 => 'mb', 20 => 'mb'];

    protected function sectionId(): string
    {
        return 'branding';
    }

    protected function section(): SettingsSection
    {
        return $this->makeSection('sl.linear.palette', 11)->navGroup(self::N . 'site');
    }

    protected function definitions(): array
    {
        return [
            $this
                ->defG('app.change_theme')
                ->group(self::G . 'theme')
                ->control('switch')
                ->label(self::L . 'change_theme')
                ->help(self::H . 'change_theme'),
            $this
                ->defG('app.default_theme')
                ->group(self::G . 'theme')
                ->control('select')
                ->options([
                    'dark' => __('admin-main-settings.options.theme.dark'),
                    'light' => __('admin-main-settings.options.theme.light'),
                ])
                ->props(['optionsMeta' => $this->themeMeta()])
                ->label(self::L . 'default_theme')
                ->help(self::H . 'default_theme')
                ->required()
                ->default('dark'),

            $this
                ->defG('app.bg_image')
                ->group(self::G . 'backgrounds')
                ->control('media')
                ->label(self::L . 'bg_image')
                ->help(self::E . 'bg_image'),
            $this
                ->defG('app.bg_image_light')
                ->group(self::G . 'backgrounds')
                ->control('media')
                ->label(self::L . 'bg_image_light'),
            $this
                ->defG('auth.modal_image')
                ->group(self::G . 'backgrounds')
                ->control('media')
                ->label(self::L . 'auth_modal_image'),

            $this
                ->defG('profile.default_avatar')
                ->group(self::G . 'profile_defaults')
                ->control('media')
                ->label(self::L . 'default_avatar'),
            $this
                ->defG('profile.default_banner')
                ->group(self::G . 'profile_defaults')
                ->control('media')
                ->label(self::L . 'default_banner'),
            $this
                ->defG('app.flute_copyright')
                ->advanced()
                ->control('switch')
                ->label(self::L . 'flute_copyright')
                ->help(self::H . 'flute_copyright'),
            $this
                ->defG('profile.max_avatar_size')
                ->input('max_avatar_size')
                ->control('select')
                ->options($this->presets('profile.max_avatar_size', self::UPLOAD_SIZES, 'mb', 2))
                ->props(['allowEmpty' => false])
                ->label(self::L . 'max_avatar_size')
                ->default(2)
                ->advanced(),
            $this
                ->defG('profile.max_banner_size')
                ->input('max_banner_size')
                ->control('select')
                ->options($this->presets('profile.max_banner_size', self::UPLOAD_SIZES, 'mb', 5))
                ->props(['allowEmpty' => false])
                ->label(self::L . 'max_banner_size')
                ->default(5)
                ->advanced(),
        ];
    }

    /** @return array<string, array<string, string>> */
    private function themeMeta(): array
    {
        $moon = '<svg viewBox="0 0 16 16" width="16" height="16" fill="none" aria-hidden="true" style="width:16px;height:16px;flex:0 0 auto"><path d="M13.4 9.6A5.6 5.6 0 0 1 6.4 2.6 5.6 5.6 0 1 0 13.4 9.6Z" fill="currentColor"/></svg>';
        $sun = '<svg viewBox="0 0 16 16" width="16" height="16" fill="none" aria-hidden="true" style="width:16px;height:16px;flex:0 0 auto"><circle cx="8" cy="8" r="3.1" fill="currentColor"/><g stroke="currentColor" stroke-width="1.3" stroke-linecap="round"><path d="M8 1.4v1.7M8 12.9v1.7M1.4 8h1.7M12.9 8h1.7M3.5 3.5l1.2 1.2M11.3 11.3l1.2 1.2M12.5 3.5l-1.2 1.2M4.7 11.3l-1.2 1.2"/></g></svg>';

        $dark = htmlspecialchars((string) __('admin-main-settings.options.theme.dark'), ENT_QUOTES, 'UTF-8');
        $light = htmlspecialchars((string) __('admin-main-settings.options.theme.light'), ENT_QUOTES, 'UTF-8');

        return [
            'dark' => ['icon' => $moon, 'itemHtml' => $moon . '<span>' . $dark . '</span>'],
            'light' => ['icon' => $sun, 'itemHtml' => $sun . '<span>' . $light . '</span>'],
        ];
    }
}
