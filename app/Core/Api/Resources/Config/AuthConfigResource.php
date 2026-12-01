<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Resources\Config;

use Flute\Core\Api\Resource\AbstractConfigResource;
use Flute\Core\Api\Schema\FieldSpec;

/**
 * Allow-list for the `auth` namespace. Captcha credentials are sensitive: masked on read, never writable.
 */
final class AuthConfigResource extends AbstractConfigResource
{
    public function namespace(): string
    {
        return 'auth';
    }

    public function title(): string
    {
        return 'Authentication settings';
    }

    public function ability(): ?string
    {
        return 'admin.system';
    }

    public function fields(): array
    {
        return [
            FieldSpec::bool('remember_me')->writable()->elevated(),
            FieldSpec::string('remember_me_duration')->writable()->elevated()->rules('nullable|string'),
            FieldSpec::bool('reset_password')->writable()->elevated(),
            FieldSpec::bool('security_token')
                ->writable()
                ->elevated()
                ->describe('Toggle: enable per-session security token'),
            FieldSpec::bool('only_social')->writable()->elevated(),
            FieldSpec::bool('only_modal')->writable(),
            FieldSpec::string('modal_image')->writable()->rules('nullable|string'),
            FieldSpec::string('terms_url')->writable()->rules('nullable|string'),
            FieldSpec::string('privacy_url')->writable()->rules('nullable|string'),
            FieldSpec::string('default_role')->writable()->elevated()->ability('admin.boss')->rules('nullable|string'),
            FieldSpec::bool('check_ip')->writable()->elevated(),

            FieldSpec::bool('registration.confirm_email')->writable()->elevated(),
            FieldSpec::bool('registration.social_supplement')->writable()->elevated(),

            FieldSpec::int('validation.login.min_length')->writable()->rules('nullable|integer|min:1|max:255'),
            FieldSpec::int('validation.login.max_length')->writable()->rules('nullable|integer|min:1|max:255'),
            FieldSpec::int('validation.password.min_length')
                ->writable()
                ->elevated()
                ->rules('nullable|integer|min:6|max:128'),
            FieldSpec::int('validation.password.max_length')
                ->writable()
                ->elevated()
                ->rules('nullable|integer|min:8|max:1024'),
            FieldSpec::int('validation.name.min_length')->writable()->rules('nullable|integer|min:1|max:255'),
            FieldSpec::int('validation.name.max_length')->writable()->rules('nullable|integer|min:1|max:255'),

            FieldSpec::bool('captcha.enabled.login')->writable()->elevated(),
            FieldSpec::bool('captcha.enabled.register')->writable()->elevated(),
            FieldSpec::bool('captcha.enabled.password_reset')->writable()->elevated(),
            FieldSpec::string('captcha.type')->writable()->elevated()->rules('nullable|string'),

            FieldSpec::string('captcha.recaptcha.site_key')->sensitive()->describe('reCAPTCHA site key'),
            FieldSpec::string('captcha.recaptcha.secret_key')->sensitive()->describe('reCAPTCHA secret key'),
            FieldSpec::string('captcha.hcaptcha.site_key')->sensitive()->describe('hCaptcha site key'),
            FieldSpec::string('captcha.hcaptcha.secret_key')->sensitive()->describe('hCaptcha secret key'),
            FieldSpec::string('captcha.yandex.client_key')->sensitive()->describe('Yandex SmartCaptcha client key'),
            FieldSpec::string('captcha.yandex.server_key')->sensitive()->describe('Yandex SmartCaptcha server key'),

            FieldSpec::bool('two_factor.enabled')->writable()->elevated(),
            FieldSpec::bool('two_factor.force')->writable()->elevated(),
            FieldSpec::string('two_factor.issuer')->writable()->elevated()->rules('nullable|string'),
            FieldSpec::int('two_factor.window')->writable()->elevated()->rules('nullable|integer|min:0|max:3'),

            FieldSpec::bool('step_up_enabled')->writable()->elevated(),
            FieldSpec::int('elevation_ttl')->writable()->elevated()->rules('nullable|integer|min:60|max:7200'),
            FieldSpec::int('elevation_max')->writable()->elevated()->rules('nullable|integer|min:60|max:86400'),
            FieldSpec::int('elevation_moderation_ttl')
                ->writable()
                ->elevated()
                ->rules('nullable|integer|min:0|max:604800'),
        ];
    }
}
