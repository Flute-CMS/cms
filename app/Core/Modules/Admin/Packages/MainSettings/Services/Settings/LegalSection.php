<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Services\Settings;

use Flute\Admin\UI\Settings\SettingDefinition;
use Flute\Admin\UI\Settings\SettingsSection;

/**
 * Requisites the legal-document placeholders read, plus the cookie banner.
 * Document texts themselves are edited at /admin/pages/legal.
 */
final class LegalSection extends SectionProvider
{
    protected function sectionId(): string
    {
        return 'legal';
    }

    protected function section(): SettingsSection
    {
        return $this
            ->makeSection('sl.linear.notebook', 46)
            ->navGroup(self::N . 'money')
            ->docs(self::G . 'legal_documents', 'site/settings-money#legal');
    }

    protected function definitions(): array
    {
        $siteName = $this->siteName();
        $sender = trim((string) $this->stored('mail.from'));

        return [
            $this->document('auth.terms_url', 'terms_url'),
            $this->document('auth.privacy_url', 'privacy_url'),
            $this->document('lk.oferta_url', 'oferta_url'),
            $this->document('legal.rules_url', 'rules_url'),
            $this
                ->defG('legal.company')
                ->input('legal_company')
                ->group(self::G . 'legal_requisites')
                ->label(self::L . 'legal_company')
                ->placeholder($siteName !== '' ? $siteName : self::P . 'legal_company')
                ->help(self::H . 'legal_company'),
            $this
                ->defG('legal.contact_email')
                ->input('legal_contact_email')
                ->group(self::G . 'legal_requisites')
                ->control('email')
                ->label(self::L . 'legal_contact_email')
                ->placeholder($sender !== '' ? $sender : self::P . 'legal_contact_email')
                ->help(self::H . 'legal_contact_email'),
            $this
                ->defG('legal.cookie_consent.enabled')
                ->input('cookie_consent_enabled')
                ->group(self::G . 'cookie_consent')
                ->control('switch')
                ->label(self::L . 'cookie_consent_enabled')
                ->help(self::H . 'cookie_consent_enabled')
                ->default(true),
            $this
                ->defG('legal.cookie_consent.text')
                ->translatable()
                ->input('cookie_consent_text')
                ->group(self::G . 'cookie_consent')
                ->when('cookie_consent_enabled')
                ->control('textarea')
                ->label(self::L . 'cookie_consent_text')
                ->placeholder(self::P . 'cookie_consent_text'),
            $this
                ->defG('legal.consent.cookie_log_days')
                ->input('cookie_log_days')
                ->group(self::G . 'cookie_consent')
                ->when('cookie_consent_enabled')
                ->control('select')
                ->options($this->presets(
                    'legal.consent.cookie_log_days',
                    [30 => 'd30', 90 => 'd90', 180 => 'd180', 365 => 'd365', 730 => 'd730', 0 => 'forever'],
                    'days',
                    365,
                ))
                ->props(['allowEmpty' => false])
                ->label(self::L . 'cookie_log_days')
                ->help(self::H . 'cookie_log_days')
                ->default(365),
            $this
                ->defG('legal.consent.required')
                ->input('consent_required')
                ->group(self::G . 'legal_consent')
                ->control('switch')
                ->label(self::L . 'consent_required')
                ->help(self::H . 'consent_required')
                ->default(true),
            $this
                ->defG('legal.consent.reconfirm')
                ->input('consent_reconfirm')
                ->group(self::G . 'legal_consent')
                ->when('consent_required')
                ->control('switch')
                ->label(self::L . 'consent_reconfirm')
                ->help(self::H . 'consent_reconfirm')
                ->default(false),
        ];
    }

    /** Where one document lives: a built-in page or an address of the admin's own. */
    private function document(string $key, string $input): SettingDefinition
    {
        return $this
            ->defG($key)
            ->input($input)
            ->group(self::G . 'legal_documents')
            ->control('select')
            ->props(['source' => 'site-pages', 'custom' => true])
            ->label(self::L . $input)
            ->placeholder(self::P . 'rules_url')
            ->help(self::H . $input);
    }
}
