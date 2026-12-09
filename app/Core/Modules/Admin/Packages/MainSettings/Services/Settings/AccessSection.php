<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Services\Settings;

use Flute\Admin\Packages\MainSettings\Support\SettingsPlacement;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Settings\SettingDefinition;
use Flute\Admin\UI\Settings\SettingsSection;
use Flute\Core\Services\EmailService;

final class AccessSection extends SectionProvider
{
    protected function sectionId(): string
    {
        return 'access';
    }

    protected function section(): SettingsSection
    {
        return $this
            ->makeSection('sl.linear.login-2', 20)
            ->navGroup(self::N . 'access')
            ->docs(self::G . 'login', 'site/settings-access#access')
            ->banner('auth_enabled', '0', 'admin-main-settings.banners.auth_off', 'warn')
            ->notice(static function (): ?Component {
                if (!config('app.auth_enabled', true) || EmailService::isConfigured()) {
                    return null;
                }
                $confirm = (bool) config('auth.registration.confirm_email');
                if (!$confirm && ( !config('auth.reset_password') || config('auth.only_social') )) {
                    return null;
                }

                return Component::make('alert', 'settings-access-mail')
                    ->props([
                        'variant' => $confirm ? 'danger' : 'warning',
                        'title' => 'admin-main-settings.notices.mail_off_title',
                        'text' => $confirm
                            ? 'admin-main-settings.notices.mail_off_confirm'
                            : 'admin-main-settings.notices.mail_off_reset',
                    ])
                    ->children([
                        Component::make('button', 'settings-access-mail-setup')->props([
                            'label' => 'admin-main-settings.hints.setup_mail',
                            'variant' => 'secondary',
                            'href' => SettingsPlacement::urlOf('mailing') . '~smtp',
                        ]),
                    ]);
            });
    }

    protected function definitions(): array
    {
        return array_merge($this->login(), $this->validation());
    }

    /** @return list<SettingDefinition> */
    private function validation(): array
    {
        // A password rule that weak sign-ups depend on is a security setting: bounded and behind sudo.
        $fields = [
            'login.min_length' => ['login_min_length', 1, 255],
            'login.max_length' => ['login_max_length', 1, 255],
            'password.min_length' => ['password_min_length', 6, 128],
            'password.max_length' => ['password_max_length', 8, 1024],
            'name.min_length' => ['name_min_length', 1, 255],
            'name.max_length' => ['name_max_length', 1, 255],
        ];

        $definitions = [];
        foreach ($fields as $path => [$input, $min, $max]) {
            $definitions[] = $this
                ->defG('auth.validation.' . $path)
                ->input($input)
                ->advanced()
                ->control('number')
                ->props(['min' => $min, 'max' => $max, 'step' => 1])
                ->sensitive(str_starts_with($path, 'password.'))
                ->label(self::L . 'val_' . $input);
        }

        return $definitions;
    }

    /** @return list<SettingDefinition> */
    private function login(): array
    {
        $roleOptions = $this->roleChoices();

        return [
            $this
                ->defG('app.auth_enabled')
                ->sensitive()
                ->group(self::G . 'login')
                ->control('switch')
                ->label(self::L . 'auth_enabled')
                ->help(self::H . 'auth_enabled')
                ->default(true),
            $this
                ->defG('auth.only_social')
                ->sensitive()
                ->group(self::G . 'login')
                ->control('buttongroup')
                ->options([
                    '0' => 'admin-main-settings.options.login_mode.standard',
                    '1' => 'admin-main-settings.options.login_mode.social',
                ])
                ->default(false)
                ->label(self::L . 'login_mode')
                ->help(self::H . 'only_social'),
            $this
                ->defG('auth.only_modal')
                ->group(self::G . 'login')
                ->control('switch')
                ->label(self::L . 'only_modal')
                ->help(self::H . 'only_modal'),
            $this
                ->defG('auth.reset_password')
                ->sensitive()
                ->group(self::G . 'login')
                ->control('switch')
                ->label(self::L . 'reset_password')
                ->help(self::H . 'reset_password')
                ->lockedWhen('only_social', '1', 'admin-main-settings.hints.pw_reset_social')
                ->default(true),
            $this
                ->defG('auth.registration.confirm_email')
                ->sensitive()
                ->input('confirm_email')
                ->group(self::G . 'registration')
                ->control('switch')
                ->label(self::L . 'confirm_email')
                ->help(self::H . 'confirm_email')
                ->lockedWhen(
                    'smtp',
                    '0',
                    'admin-main-settings.hints.confirm_email_smtp',
                    '#mailing~smtp',
                    'admin-main-settings.hints.setup_mail',
                ),
            $this
                ->defG('auth.registration.social_supplement')
                ->sensitive()
                ->input('social_supplement')
                ->group(self::G . 'registration')
                ->control('switch')
                ->label(self::L . 'social_supplement')
                ->help(self::H . 'social_supplement'),
            $this
                ->defG('auth.default_role')
                ->sensitive()
                ->input('default_role')
                ->group(self::G . 'registration')
                ->control('select')
                ->options($roleOptions)
                ->props(['source' => 'roles'])
                ->label(self::L . 'default_role')
                ->help(self::H . 'default_role'),
        ];
    }

    /**
     * Plain id => name map; the coloured row is drawn by the roles option view, not built here.
     *
     * @return array<int|string, string>
     */
    private function roleChoices(): array
    {
        return ['' => (string) __('admin-main-settings.labels.no_role')] + self::roleNames();
    }
}
