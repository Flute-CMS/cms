<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Services\Settings;

use Closure;
use Flute\Admin\Packages\MainSettings\Support\SettingsPlacement;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Settings\SettingDefinition;
use Flute\Admin\UI\Settings\SettingsPersister;
use Flute\Admin\UI\Settings\SettingsSection;

/**
 * Sessions, two-factor, captcha and step-up: everything that hardens sign-in
 * once it is set up in {@see AccessSection}.
 */
final class SecuritySection extends SectionProvider
{
    private const ASK = 'step_up';

    private const MODERATION = 'auth.elevation_moderation_ttl';

    private const CAPTCHA_FORMS = ['login', 'register', 'password_reset'];

    private const CAPTCHA_PROVIDERS = [
        'recaptcha_v2' => ['prefix' => 'auth.captcha.recaptcha', 'input' => 'recaptcha'],
        'recaptcha_v3' => ['prefix' => 'auth.captcha.recaptcha_v3', 'input' => 'recaptcha_v3'],
        'hcaptcha' => ['prefix' => 'auth.captcha.hcaptcha', 'input' => 'hcaptcha'],
        'turnstile' => ['prefix' => 'auth.captcha.turnstile', 'input' => 'turnstile'],
    ];

    /**
     * The "ask again" choice posts one word and is stored as the on/off setting plus the moderation time, where 0
     * asks moderation like any sensitive action. Every reader of the posted section goes through this first.
     *
     * @param list<SettingDefinition> $definitions
     * @param array<string, mixed> $posted
     * @return array{0: list<SettingDefinition>, 1: array<string, mixed>}
     */
    public static function fold(array $definitions, array $posted): array
    {
        $rest = array_values(array_filter(
            $definitions,
            static fn(SettingDefinition $d): bool => $d->key !== 'auth.step_up_enabled' || $d->input !== self::ASK,
        ));
        $choice = $posted[self::ASK] ?? null;
        if (count($rest) === count($definitions) || !in_array($choice, ['sensitive', 'all', 'never'], true)) {
            return [$rest, $posted];
        }

        $posted['step_up_enabled'] = $choice === 'never' ? '0' : '1';
        $rest[] = SettingDefinition::make('auth.step_up_enabled')
            ->input('step_up_enabled')
            ->control('switch')
            ->sensitive()
            ->label(self::L . self::ASK);

        if ($choice === 'all') {
            $rest = array_values(array_filter(
                $rest,
                static fn(SettingDefinition $d): bool => $d->key !== self::MODERATION,
            ));
            $posted['elevation_moderation_ttl'] = 0;
            $rest[] = SettingDefinition::make(self::MODERATION)
                ->input('elevation_moderation_ttl')
                ->control('number')
                ->sensitive()
                ->label(self::L . 'elevation_moderation_ttl');
        }

        return [$rest, $posted];
    }

    /**
     * Why the posted times cannot be saved together, by input name.
     *
     * @param list<SettingDefinition> $definitions already folded
     * @param array<string, mixed> $posted
     * @return array<string, string>
     */
    public static function refusal(array $definitions, array $posted): array
    {
        $persister = new SettingsPersister();
        $values = [];
        foreach ($definitions as $definition) {
            $values[$definition->key] = $persister->resolveValue($definition, $posted);
        }
        $of = static fn(string $key): int => is_numeric($values[$key] ?? null) ? (int) $values[$key] : 0;
        $idle = $of('auth.elevation_ttl');
        $cap = $of('auth.elevation_max');
        $moderation = $of(self::MODERATION);

        $keys = self::missingCaptchaKeys(static fn(string $key): mixed => $values[$key] ?? config($key));
        if ($keys !== []) {
            return array_fill_keys($keys, (string) __('admin-main-settings.messages.captcha_key_missing'));
        }

        // Saved from a request the site reads as plain http, the redirect would loop on every page, this one included.
        if (filter_var($values['app.force_https'] ?? false, FILTER_VALIDATE_BOOLEAN) && !request()->isSecure()) {
            return ['force_https' => (string) __('admin-main-settings.messages.force_https_insecure')];
        }

        return match (true) {
            $cap > 0 && $cap < $idle => [
                'elevation_max' => (string) __('admin-main-settings.messages.elevation_max_short'),
            ],
            $moderation > 0 && $moderation < $cap => [
                'elevation_moderation_ttl' => (string) __('admin-main-settings.messages.elevation_moderation_short'),
            ],
            default => [],
        };
    }

    protected function sectionId(): string
    {
        return 'security';
    }

    protected function section(): SettingsSection
    {
        return $this
            ->makeSection('sl.linear.shield-check', 21)
            ->navGroup(self::N . 'access')
            ->docs(self::G . 'captcha', 'site/settings-access#captcha')
            ->notice(static function (): ?Component {
                $keys = self::missingCaptchaKeys(static fn(string $key): mixed => config($key));
                if ($keys === []) {
                    return null;
                }

                return Component::make('alert', 'settings-security-captcha')
                    ->props([
                        'variant' => 'danger',
                        'title' => 'admin-main-settings.notices.captcha_title',
                        'text' => 'admin-main-settings.notices.captcha_text',
                    ])
                    ->children([
                        Component::make('button', 'settings-security-captcha-keys')->props([
                            'label' => 'admin-main-settings.notices.captcha_action',
                            'variant' => 'secondary',
                            'href' => SettingsPlacement::urlOf('security') . '~' . $keys[0],
                        ]),
                    ]);
            });
    }

    /**
     * Input names of the chosen provider's keys left empty while captcha guards a form: sign-in then fails for everyone.
     *
     * @param Closure(string): mixed $value
     * @return list<string>
     */
    private static function missingCaptchaKeys(Closure $value): array
    {
        $guarded = array_filter(self::CAPTCHA_FORMS, static fn(string $form): bool => filter_var(
            $value('auth.captcha.enabled.' . $form),
            FILTER_VALIDATE_BOOLEAN,
        ));
        $provider = self::CAPTCHA_PROVIDERS[(string) $value('auth.captcha.type')] ?? null;
        if ($guarded === [] || $provider === null) {
            return [];
        }

        $missing = [];
        foreach (['site_key', 'secret_key'] as $key) {
            $stored = $value($provider['prefix'] . '.' . $key);
            if (trim(is_scalar($stored) ? (string) $stored : '') === '') {
                $missing[] = $provider['input'] . '_' . $key;
            }
        }

        return $missing;
    }

    protected function definitions(): array
    {
        return array_merge($this->sessions(), $this->twoFactor(), $this->captcha(), $this->stepUp());
    }

    /** @return list<SettingDefinition> */
    private function stepUp(): array
    {
        return [
            $this
                ->defG('auth.step_up_enabled')
                ->sensitive()
                ->input(self::ASK)
                ->advanced()
                ->control('select')
                ->options([
                    'sensitive' => 'admin-main-settings.options.step_up.sensitive',
                    'all' => 'admin-main-settings.options.step_up.all',
                    'never' => 'admin-main-settings.options.step_up.never',
                ])
                ->props(['allowEmpty' => false])
                ->value($this->asks())
                ->label(self::L . self::ASK)
                ->help(self::H . self::ASK),
            $this->elevationTime(
                'elevation_ttl',
                [300 => 'm5', 900 => 'm15', 1800 => 'm30', 3600 => 'h1', 7200 => 'h2'],
                900,
            ),
            $this->elevationTime(
                'elevation_max',
                [3600 => 'h1', 7200 => 'h2', 14400 => 'h4', 28800 => 'h8', 43200 => 'h12', 86400 => 'd1'],
                14400,
            ),
            $this->elevationTime(
                'elevation_moderation_ttl',
                [14400 => 'h4', 43200 => 'h12', 86400 => 'd1', 259200 => 'd3', 604800 => 'd7'],
                43200,
                'sensitive',
            ),
            $this
                ->defG('auth.owner_recovery')
                ->sensitive()
                ->input('owner_recovery')
                ->advanced()
                ->control('switch')
                ->label(self::L . 'owner_recovery')
                ->help(self::H . 'owner_recovery')
                ->default(true),
            $this
                ->defG('app.csp_enforce')
                ->sensitive()
                ->input('csp_enforce')
                ->advanced()
                ->control('switch')
                ->label(self::L . 'csp_enforce')
                ->help(self::H . 'csp_enforce'),
            $this
                ->defG('app.force_https')
                ->sensitive()
                ->input('force_https')
                ->advanced()
                ->control('switch')
                ->label(self::L . 'force_https')
                ->help(self::H . 'force_https'),
        ];
    }

    /** @param array<int, string> $presets */
    private function elevationTime(
        string $name,
        array $presets,
        int $default,
        string $shown = 'sensitive,all',
    ): SettingDefinition {
        $options = $this->presets('auth.' . $name, $presets, 'seconds', $default);
        $stored = $this->stored('auth.' . $name);
        $definition = $this
            ->defG('auth.' . $name)
            ->sensitive()
            ->input($name)
            ->advanced()
            ->when(self::ASK, $shown)
            ->control('select')
            ->options(static fn(): array => array_filter(
                $options(),
                static fn(int $seconds): bool => $seconds > 0,
                ARRAY_FILTER_USE_KEY,
            ))
            ->props(['allowEmpty' => false])
            ->label(self::L . $name)
            ->help(self::H . $name);

        // A stored 0 is not a time: the list opens on the default one.
        return is_numeric($stored) && (int) $stored > 0 ? $definition : $definition->value($default);
    }

    private function asks(): string
    {
        if (!filter_var($this->stored('auth.step_up_enabled') ?? true, FILTER_VALIDATE_BOOLEAN)) {
            return 'never';
        }
        $moderation = $this->stored(self::MODERATION);

        return is_numeric($moderation) && (int) $moderation <= 0 ? 'all' : 'sensitive';
    }

    /** @return list<SettingDefinition> */
    private function sessions(): array
    {
        return [
            $this
                ->defG('auth.remember_me')
                ->sensitive()
                ->group(self::G . 'sessions')
                ->control('switch')
                ->label(self::L . 'remember_me')
                ->help(self::H . 'remember_me')
                ->default(true),
            $this
                ->defG('auth.remember_me_duration')
                ->sensitive()
                ->group(self::G . 'sessions')
                ->when('remember_me')
                ->control('select')
                ->options($this->presets(
                    'auth.remember_me_duration',
                    [86400 => 'd1', 604800 => 'd7', 2592000 => 'd30', 7776000 => 'd90'],
                    'seconds',
                    2592000,
                ))
                ->required()
                ->default('2592000')
                ->label(self::L . 'remember_me_duration')
                ->help(self::H . 'remember_me_duration'),
            $this
                ->defG('auth.check_ip')
                ->sensitive()
                ->group(self::G . 'sessions')
                ->control('switch')
                ->label(self::L . 'check_ip')
                ->help(self::H . 'check_ip')
                ->default(false),
            $this
                ->defG('auth.security_token')
                ->sensitive()
                ->group(self::G . 'sessions')
                ->control('switch')
                ->label(self::L . 'security_token')
                ->help(self::H . 'security_token'),
            $this
                ->defG('profile.change_uri')
                ->input('change_uri')
                ->group(self::G . 'sessions')
                ->control('switch')
                ->label(self::L . 'change_uri')
                ->help(self::H . 'change_uri')
                ->default(true),
        ];
    }

    /** @return list<SettingDefinition> */
    private function twoFactor(): array
    {
        $siteName = $this->siteName();

        return [
            $this
                ->defG('auth.two_factor.enabled')
                ->sensitive()
                ->input('two_factor_enabled')
                ->group(self::G . 'twofactor')
                ->control('switch')
                ->label(self::L . 'two_factor_enabled')
                ->help(self::H . 'two_factor_enabled'),
            $this
                ->defG('auth.two_factor.force')
                ->sensitive()
                ->input('two_factor_force')
                ->group(self::G . 'twofactor')
                ->when('two_factor_enabled')
                ->control('switch')
                ->label(self::L . 'two_factor_force')
                ->help(self::H . 'two_factor_force'),
            $this
                ->defG('auth.two_factor.issuer')
                ->sensitive()
                ->input('two_factor_issuer')
                ->group(self::G . 'twofactor')
                ->when('two_factor_enabled')
                ->label(self::L . 'two_factor_issuer')
                ->placeholder($siteName !== '' ? $siteName : self::P . 'two_factor_issuer')
                ->help(self::H . 'two_factor_issuer'),
            $this
                ->defG('auth.two_factor.window')
                ->sensitive()
                ->input('two_factor_window')
                ->group(self::G . 'twofactor')
                ->when('two_factor_enabled')
                ->control('select')
                ->options($this->presets(
                    'auth.two_factor.window',
                    [0 => 'codes0', 1 => 'codes1', 2 => 'codes2', 3 => 'codes3'],
                    'codes',
                    1,
                ))
                ->props(['allowEmpty' => false])
                ->default(1)
                ->label(self::L . 'two_factor_window')
                ->help(self::H . 'two_factor_window'),
        ];
    }

    /** @return list<SettingDefinition> */
    private function captcha(): array
    {
        $enabledAnywhere = 'captcha_enabled_login,captcha_enabled_register,captcha_enabled_password_reset';

        $definitions = [
            $this
                ->defG('auth.captcha.enabled.login')
                ->sensitive()
                ->input('captcha_enabled_login')
                ->group(self::G . 'captcha')
                ->control('switch')
                ->label(self::L . 'captcha_enabled_login')
                ->help(self::H . 'captcha_enabled_login'),
            $this
                ->defG('auth.captcha.enabled.register')
                ->sensitive()
                ->input('captcha_enabled_register')
                ->group(self::G . 'captcha')
                ->control('switch')
                ->label(self::L . 'captcha_enabled_register')
                ->help(self::H . 'captcha_enabled_register'),
            $this
                ->defG('api.auth.captcha_exempt')
                ->sensitive()
                ->input('api_captcha_exempt')
                ->group(self::G . 'captcha')
                ->within('captcha_enabled_login,captcha_enabled_register')
                ->control('switch')
                ->label(self::L . 'api_captcha_exempt')
                ->help(self::H . 'api_captcha_exempt'),
            $this
                ->defG('auth.captcha.enabled.password_reset')
                ->sensitive()
                ->input('captcha_enabled_password_reset')
                ->group(self::G . 'captcha')
                ->control('switch')
                ->label(self::L . 'captcha_enabled_password_reset')
                ->help(self::H . 'captcha_enabled_password_reset')
                ->lockedWhen('only_social', '1', 'admin-main-settings.hints.captcha_reset_social'),
            $this
                ->defG('auth.captcha.type')
                ->sensitive()
                ->input('captcha_type')
                ->group(self::G . 'captcha')
                ->within($enabledAnywhere)
                ->control('select')
                ->required()
                ->default('recaptcha_v2')
                ->options([
                    'recaptcha_v2' => 'reCAPTCHA v2',
                    'recaptcha_v3' => 'reCAPTCHA v3',
                    'hcaptcha' => 'hCaptcha',
                    'turnstile' => 'Cloudflare Turnstile',
                ])
                ->label(self::L . 'captcha_type'),
        ];

        foreach (self::CAPTCHA_PROVIDERS as $type => $provider) {
            foreach (['site_key', 'secret_key'] as $key) {
                $input = $provider['input'] . '_' . $key;
                $definition = $this
                    ->defG($provider['prefix'] . '.' . $key)
                    ->sensitive()
                    ->input($input)
                    ->group(self::G . 'captcha')
                    ->within($enabledAnywhere)
                    ->when('captcha_type', $type)
                    ->label(self::L . $input)
                    ->placeholder(self::P . $input);
                // Secrets stay masked on screen; the public site key does not need to be.
                $definitions[] = $key === 'secret_key' ? $definition->control('password') : $definition;
            }
        }

        $definitions[] = $this
            ->defG('auth.captcha.recaptcha_v3.score_threshold')
            ->sensitive()
            ->input('recaptcha_v3_score_threshold')
            ->group(self::G . 'captcha')
            ->within($enabledAnywhere)
            ->when('captcha_type', 'recaptcha_v3')
            ->control('number')
            ->props(['min' => 0, 'max' => 1, 'step' => 0.01])
            ->default('0.5')
            ->label(self::L . 'recaptcha_v3_score_threshold')
            ->placeholder(self::P . 'recaptcha_v3_score_threshold')
            ->help(self::H . 'recaptcha_v3_score_threshold');

        return $definitions;
    }
}
