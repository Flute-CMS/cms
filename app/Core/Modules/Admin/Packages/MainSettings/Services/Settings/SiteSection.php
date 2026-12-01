<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Services\Settings;

use Flute\Admin\Packages\MainSettings\Support\SettingsPlacement;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Settings\SettingsSection;
use Throwable;

/**
 * General site settings: name, address and the big feature switches.
 */
final class SiteSection extends SectionProvider
{
    protected function sectionId(): string
    {
        return 'site';
    }

    protected function section(): SettingsSection
    {
        return $this
            ->makeSection('sl.linear.window-frame', 10)
            ->navGroup(self::N . 'site')
            ->notice(static function (): ?Component {
                $url = trim((string) config('app.url'));
                try {
                    $host = (string) request()->getHost();
                } catch (Throwable) {
                    return null;
                }
                // Hosts only: a proxy in front of the site may swap http and https.
                $stored = (string) parse_url($url, PHP_URL_HOST);
                if ($url === '' || $host === '' || strcasecmp($stored, $host) === 0) {
                    return null;
                }

                return Component::make('alert', 'settings-site-url')
                    ->props([
                        'variant' => 'warning',
                        'title' => 'admin-main-settings.notices.url_title',
                        'text' => __('admin-main-settings.notices.url_text', [':url' => $url, ':host' => $host]),
                    ])
                    ->children([
                        Component::make('button', 'settings-site-url-fix')->props([
                            'label' => 'admin-main-settings.notices.url_action',
                            'variant' => 'secondary',
                            'href' => SettingsPlacement::urlOf('site') . '~url',
                        ]),
                    ]);
            });
    }

    protected function definitions(): array
    {
        $origin = $this->requestOrigin();
        $url = $this
            ->defG('app.url')
            ->sensitive()
            ->group(self::G . 'site_identity')
            ->control('url')
            ->label(self::L . 'site_url')
            ->placeholder($origin !== '' ? $origin : self::P . 'site_url')
            ->help(self::H . 'site_url')
            ->required();

        return [
            $this
                ->defG('app.name')
                ->translatable()
                ->group(self::G . 'site_identity')
                ->label(self::L . 'site_name')
                ->placeholder(self::P . 'site_name')
                ->required(),
            // Not set yet: offer the address the admin has open right now.
            trim((string) $this->stored('app.url')) === '' && $origin !== '' ? $url->value($origin) : $url,

            $this
                ->defG('app.logo')
                ->group(self::G . 'logos')
                ->control('media')
                ->label(self::L . 'logo'),
            $this
                ->defG('app.logo_light')
                ->group(self::G . 'logos')
                ->control('media')
                ->label(self::L . 'logo_light'),
            $this
                ->defG('app.icon')
                ->input('app_icon')
                ->group(self::G . 'logos')
                ->control('media')
                ->props(['accept' => 'image/png,image/webp,image/jpeg', 'aspect' => '1:1'])
                ->label(self::L . 'app_icon')
                ->help(self::H . 'app_icon'),

            $this
                ->defG('app.profile_enabled')
                ->group(self::G . 'features')
                ->control('switch')
                ->label(self::L . 'profile_enabled')
                ->help(self::H . 'profile_enabled')
                ->default(true),
            $this
                ->defG('app.tips')
                ->input('tips')
                ->group(self::G . 'features')
                ->control('switch')
                ->label(self::L . 'tips')
                ->help(self::H . 'tips')
                ->default(true),
            $this
                ->defG('app.announcements_enabled')
                ->input('announcements_enabled')
                ->group(self::G . 'features')
                ->control('switch')
                ->label(self::L . 'announcements_enabled')
                ->help(self::H . 'announcements_enabled')
                ->default(true),
            // app.flute_key is not a field: it is bound through the Flute key modal
            // (FluteKeySurface), shown masked by SettingsPage in this section.
        ];
    }
}
