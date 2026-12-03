<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use Flute\Admin\Packages\MainSettings\Services\Settings\SecuritySection;
use Flute\Admin\UI\Settings\SettingsPersister;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Core\Api\Http\Controllers\AuthApiController;
use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Modules\Auth\Events\LoginValidatingEvent;
use Flute\Core\Services\ConfigurationService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ApiPasswordAuthGateTest extends IntegrationTestCase
{
    public function test_api_login_and_registration_close_with_the_site_sign_in(): void
    {
        $app = $this->boot();
        app(ConfigurationService::class)->set('app.auth_enabled', false);

        self::assertSame('feature_disabled', $this->code($app, 'login', ['login' => 'nobody', 'password' => 'x']));
        self::assertSame('feature_disabled', $this->code($app, 'register', $this->registration()));
    }

    public function test_a_captcha_the_site_asks_for_closes_the_api_unless_exempted(): void
    {
        $app = $this->boot();
        app(ConfigurationService::class)->set('auth.captcha.enabled.login', true);

        self::assertSame('feature_disabled', $this->code($app, 'login', ['login' => 'nobody', 'password' => 'x']));

        app(ConfigurationService::class)->set('api.auth.captcha_exempt', true);
        self::assertSame('invalid_credentials', $this->code($app, 'login', [
            'login' => 'nobody_' . bin2hex(random_bytes(4)),
            'password' => 'Str0ng-pass-phrase',
        ]));
    }

    public function test_the_captcha_exemption_is_a_confirmed_switch_of_the_security_settings(): void
    {
        $this->boot();
        $registry = new SettingsRegistry();
        ( new SecuritySection() )->register($registry);
        $definitions = array_values(array_filter(
            $registry->definitionsFor('security'),
            static fn($definition): bool => $definition->key === 'api.auth.captcha_exempt',
        ));

        self::assertCount(1, $definitions);
        self::assertTrue($definitions[0]->sensitive);
        self::assertNotSame('admin-main-settings.popovers.api_captcha_exempt', __($definitions[0]->help));

        ( new SettingsPersister() )->persist($definitions, ['api_captcha_exempt' => '1']);
        self::assertTrue(config('api.auth.captcha_exempt'));
    }

    public function test_module_login_rules_apply_to_the_api(): void
    {
        $app = $this->boot();
        events()->addListener(LoginValidatingEvent::NAME, static function (LoginValidatingEvent $event): void {
            $event->addError('loginOrEmail', 'refused by a module');
        });

        self::assertSame('validation_failed', $this->code($app, 'login', ['login' => 'nobody', 'password' => 'x']));
    }

    private function boot(): App
    {
        $app = $this->bootApp('/api/v1/auth/login', 'POST');
        $app->get(DatabaseConnection::class)->getOrm();
        $app->get(FluteRequest::class)->server->set(
            'REMOTE_ADDR',
            '10.' . random_int(0, 255) . '.' . random_int(0, 255) . '.' . random_int(1, 254),
        );
        app(ConfigurationService::class)->set('auth.captcha.enabled.login', false);
        app(ConfigurationService::class)->set('auth.captcha.enabled.register', false);

        return $app;
    }

    /** @return array<string, string> */
    private function registration(): array
    {
        $tag = bin2hex(random_bytes(4));

        return [
            'email' => "gate_{$tag}@example.test",
            'login' => "gate{$tag}",
            'name' => 'Gate',
            'password' => 'Str0ng-pass-phrase',
        ];
    }

    /** @param array<string, mixed> $payload */
    private function code(App $app, string $action, array $payload): string
    {
        $request = FluteRequest::create(
            '/api/v1/auth/' . $action,
            'POST',
            [],
            [],
            [],
            [
                'REMOTE_ADDR' => $app->get(FluteRequest::class)->server->get('REMOTE_ADDR'),
            ],
            json_encode($payload),
        );
        $app->bind(FluteRequest::class, $request);
        $body = (array) json_decode(
            (string) $app->get(AuthApiController::class)->{$action}($request)->getContent(),
            true,
        );

        return (string) ( $body['errors'][0]['code'] ?? 'accepted' );
    }
}
