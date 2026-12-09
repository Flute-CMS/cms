<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Services\Settings;

use Flute\Admin\UI\Settings\SettingsSection;

final class MailingSection extends SectionProvider
{
    protected function sectionId(): string
    {
        return 'mailing';
    }

    protected function section(): SettingsSection
    {
        return $this
            ->makeSection('sl.linear.letter', 40)
            ->navGroup(self::N . 'communication')
            ->docs(self::G . 'smtp', 'site/settings-mail#smtp');
    }

    protected function definitions(): array
    {
        $host = (string) parse_url((string) $this->stored('app.url') ?: $this->requestOrigin(), PHP_URL_HOST);

        return [
            $this
                ->defG('mail.smtp')
                ->sensitive()
                ->group(self::G . 'smtp')
                ->control('switch')
                ->label(self::L . 'smtp')
                ->help(self::H . 'smtp'),
            $this
                ->defG('mail.host')
                ->sensitive()
                ->group(self::G . 'smtp')
                ->when('smtp')
                ->required()
                ->label(self::L . 'host')
                ->placeholder(self::P . 'host'),
            $this
                ->defG('mail.port')
                ->sensitive()
                ->group(self::G . 'smtp')
                ->when('smtp')
                ->required()
                ->control('number')
                ->props(['min' => 1, 'max' => 65535, 'step' => 1])
                ->default('587')
                ->label(self::L . 'port')
                ->placeholder(self::P . 'port')
                ->help(self::H . 'port'),
            $this
                ->defG('mail.username')
                ->sensitive()
                ->group(self::G . 'smtp')
                ->when('smtp')
                ->required()
                ->label(self::L . 'username')
                ->placeholder(self::P . 'username'),
            $this
                ->defG('mail.password')
                ->sensitive()
                ->group(self::G . 'smtp')
                ->when('smtp')
                ->control('password')
                ->label(self::L . 'password')
                ->placeholder(self::P . 'password'),
            $this
                ->defG('mail.secure')
                ->sensitive()
                ->group(self::G . 'smtp')
                ->when('smtp')
                ->required()
                ->control('select')
                ->default('tls')
                ->options(['tls' => 'TLS', 'ssl' => 'SSL'])
                ->label(self::L . 'secure')
                ->placeholder(self::P . 'secure'),
            $this
                ->defG('mail.from')
                ->group(self::G . 'smtp')
                ->when('smtp')
                ->required()
                ->control('email')
                ->label(self::L . 'from')
                ->placeholder($host !== '' ? 'noreply@' . $host : self::P . 'from')
                ->help(self::H . 'from'),
            $this
                ->defG('mail.auth_mode')
                ->sensitive()
                ->input('auth_mode')
                ->advanced()
                ->when('smtp')
                ->control('buttongroup')
                ->options([
                    'login' => 'admin-main-settings.options.mail_auth_mode.login',
                    'plain' => 'admin-main-settings.options.mail_auth_mode.plain',
                    'cram-md5' => 'admin-main-settings.options.mail_auth_mode.cram_md5',
                ])
                ->label(self::L . 'mail_auth_mode')
                ->help(self::H . 'mail_auth_mode')
                ->default('login'),
        ];
    }
}
