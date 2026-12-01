<?php

declare(strict_types = 1);

/*
 * Guests denied; enrolment needs a verified TOTP; disabling needs confirmation.
 */

namespace Flute\Core\Wire\Surfaces {
    // Mutable test doubles for the global helpers the surface reaches for.
    $GLOBALS['__tfa_user'] = null;
    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key, array $args = []): string
        {
            return $key;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\user')) {
        function user(): object
        {
            return new class() {
                public function getCurrentUser(): mixed
                {
                    return $GLOBALS['__tfa_user'];
                }
            };
        }
    }

    // Throttle double: throws once __tfa_throttle_left hits zero (null = unlimited).
    $GLOBALS['__tfa_throttle_left'] = null;

    if (!function_exists(__NAMESPACE__ . '\\throttler')) {
        function throttler(): object
        {
            return new class() {
                public function throttle(array $criteria, int $supply, int $interval, ?int $rustiness = null): float
                {
                    if ($GLOBALS['__tfa_throttle_left'] === null) {
                        return (float) $supply;
                    }
                    if ($GLOBALS['__tfa_throttle_left'] <= 0) {
                        throw new \Flute\Core\Exceptions\TooManyRequestsException();
                    }
                    $GLOBALS['__tfa_throttle_left']--;

                    return (float) $supply;
                }
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\view')) {
        function view(string $name, array $data = []): string
        {
            return '<div data-view="' . $name . '"></div>';
        }
    }
}

namespace Flute\Tests\Unit\Core\Wire {
    use DateTimeImmutable;
    use Flute\Admin\UI\Action\ActionResult;
    use Flute\Admin\UI\PageContext;
    use Flute\Core\Database\Entities\User;
    use Flute\Core\Router\Annotations\Route;
    use Flute\Core\Services\TwoFactorService;
    use Flute\Core\Wire\Controllers\WireActionController;
    use Flute\Core\Wire\Surfaces\TwoFactorWireSurface;
    use Flute\Tests\Support\FluteTestCase;
    use ReflectionMethod;
    use Symfony\Component\HttpFoundation\Session\Session;
    use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

    /**
     * Extends the real User so the surface's `instanceof User` identity guard and
     * the TwoFactorService type-hints are satisfied; two_factor_* drive
     * hasTwoFactorEnabled().
     */
    final class FakeTfaUser extends User
    {
        public function __construct(bool $enabled = false)
        {
            parent::__construct();
            $this->id = 1;
            if ($enabled) {
                $this->two_factor_secret = 'ENABLEDSECRET';
                $this->two_factor_confirmed_at = new DateTimeImmutable();
            }
        }
    }

    /**
     * Spy: records security-relevant calls; verifyCodeWithSecret() answers with the canned result.
     */
    final class SpyTwoFactorService extends TwoFactorService
    {
        public bool $enabled = false;

        public bool $disabled = false;

        public function __construct(
            private bool $verifyResult = true,
        ) {
            // Intentionally skip parent constructor (no ConfigurationService needed).
        }

        public function generateSecretKey(): string
        {
            return 'SECRET234567';
        }

        public function generateRecoveryCodes(int $count = 8): array
        {
            return ['AAAA-BBBB', 'CCCC-DDDD'];
        }

        public function hashRecoveryCodes(array $codes): array
        {
            return $codes;
        }

        public function getQrCodeUri(\Flute\Core\Database\Entities\User $user, string $secret): string
        {
            return 'otpauth://stub';
        }

        public function verifyCodeWithSecret(string $secret, string $code): bool
        {
            return $this->verifyResult;
        }

        public function verifyCode(\Flute\Core\Database\Entities\User $user, string $code): bool
        {
            return $code === '123456';
        }

        public function verifyRecoveryCode(\Flute\Core\Database\Entities\User $user, string $code): bool
        {
            return false;
        }

        public function enableForUser(
            \Flute\Core\Database\Entities\User $user,
            string $secret,
            array $recoveryCodes,
        ): void {
            $this->enabled = true;
        }

        public function disableForUser(\Flute\Core\Database\Entities\User $user, bool $keepThisSession = true): void
        {
            $this->disabled = true;
        }
    }

    final class TwoFactorWireSurfaceTest extends FluteTestCase
    {
        private Session $session;

        protected function setUp(): void
        {
            parent::setUp();
            $GLOBALS['__tfa_user'] = null;
            $this->session = new Session(new MockArraySessionStorage());
            $GLOBALS['__tfa_throttle_left'] = null;
        }

        private function surface(bool $verify = true): TwoFactorWireSurface
        {
            return new TwoFactorWireSurface(new SpyTwoFactorService($verify), $this->session);
        }

        private function ctx(array $input = []): PageContext
        {
            return PageContext::permissive($input);
        }

        public function test_guest_is_not_authorized_for_the_surface(): void
        {
            $GLOBALS['__tfa_user'] = null;

            self::assertFalse($this->surface()->authorize($this->ctx()));
        }

        public function test_authenticated_user_is_authorized(): void
        {
            $GLOBALS['__tfa_user'] = new FakeTfaUser();

            self::assertTrue($this->surface()->authorize($this->ctx()));
        }

        public function test_wire_post_route_carries_web_middleware_for_csrf_and_throttle(): void
        {
            $method = new ReflectionMethod(WireActionController::class, 'dispatch');
            $route = $method->getAttributes(Route::class)[0]->newInstance();

            self::assertContains('POST', $route->getMethods());
            self::assertContains('web', (array) $route->getMiddleware());
        }

        public function test_confirm_setup_rejects_non_six_char_code_without_enabling(): void
        {
            $GLOBALS['__tfa_user'] = new FakeTfaUser();
            $this->session->replace(['2fa_temp_secret' => 'S', '2fa_temp_codes' => ['x']]);
            $spy = new SpyTwoFactorService(true);
            $surface = new TwoFactorWireSurface($spy, $this->session);

            $result = $surface->confirmSetup($this->ctx(['verificationCode' => '123']));

            self::assertInstanceOf(ActionResult::class, $result);
            self::assertFalse($result->isOk(), 'short code must fail validation');
            self::assertFalse($spy->enabled, '2FA must NOT be enabled on a bad code');
        }

        public function test_confirm_setup_rejects_invalid_totp_without_enabling(): void
        {
            $GLOBALS['__tfa_user'] = new FakeTfaUser();
            $this->session->replace(['2fa_temp_secret' => 'S', '2fa_temp_codes' => ['x']]);
            $spy = new SpyTwoFactorService(verifyResult: false);
            $surface = new TwoFactorWireSurface($spy, $this->session);

            $result = $surface->confirmSetup($this->ctx(['verificationCode' => '000000']));

            self::assertFalse($result->isOk(), 'a TOTP mismatch must fail');
            self::assertFalse($spy->enabled, '2FA must NOT be enabled when TOTP fails');
        }

        public function test_confirm_setup_with_valid_code_enables_2fa(): void
        {
            $GLOBALS['__tfa_user'] = new FakeTfaUser();
            $this->session->replace(['2fa_temp_secret' => 'S', '2fa_temp_codes' => ['x']]);
            $spy = new SpyTwoFactorService(verifyResult: true);
            $surface = new TwoFactorWireSurface($spy, $this->session);

            $result = $surface->confirmSetup($this->ctx(['verificationCode' => '123456']));

            self::assertTrue($spy->enabled, 'a verified 6-char code must enable 2FA');
            self::assertTrue($result->isOk());
            self::assertArrayNotHasKey('2fa_temp_secret', $this->session->all());
            self::assertTrue($this->session->all()['2fa_show_recovery']);
            self::assertSame(
                $GLOBALS['__tfa_user']->id,
                $this->session->get(\Flute\Core\Authorization\ElevationService::FRESH_FACTOR_KEY),
                'a factor set up here never confirms this session',
            );
        }

        public function test_setup_cannot_replace_an_enabled_secret(): void
        {
            $GLOBALS['__tfa_user'] = new FakeTfaUser(enabled: true);
            $this->session->replace(['2fa_temp_secret' => 'S', '2fa_temp_codes' => ['x']]);
            $spy = new SpyTwoFactorService(verifyResult: true);
            $surface = new TwoFactorWireSurface($spy, $this->session);

            $surface->startSetup($this->ctx());
            $surface->confirmSetup($this->ctx(['verificationCode' => '123456']));

            self::assertFalse($spy->enabled);
            self::assertSame('S', $this->session->get('2fa_temp_secret'));
        }

        public function test_six_char_validation_matches_yoyo_rule(): void
        {
            $surface = $this->surface();

            self::assertTrue($surface->isSixCharCode('123456'));
            self::assertFalse($surface->isSixCharCode('12345'));
            self::assertFalse($surface->isSixCharCode('1234567'));
            self::assertFalse($surface->isSixCharCode(123456));
            self::assertFalse($surface->isSixCharCode(null));
        }

        public function test_disable_without_confirmation_does_not_tear_down_2fa(): void
        {
            $GLOBALS['__tfa_user'] = new FakeTfaUser(enabled: true);
            $spy = new SpyTwoFactorService(true);
            $surface = new TwoFactorWireSurface($spy, $this->session);

            $result = $surface->disable($this->ctx());

            self::assertFalse($spy->disabled, 'disable must require explicit confirmation');

            $events = array_column($result->operations(), 'event');
            self::assertContains('flute:confirm', $events);
        }

        public function test_disable_with_confirmation_tears_down_2fa(): void
        {
            $GLOBALS['__tfa_user'] = new FakeTfaUser(enabled: true);
            $spy = new SpyTwoFactorService(true);
            $surface = new TwoFactorWireSurface($spy, $this->session);

            $surface->disable($this->ctx(['confirmed' => '1', 'code' => '123456']));

            self::assertTrue($spy->disabled, 'confirmed disable must call disableForUser');
        }

        public function test_disable_is_refused_once_the_code_budget_is_spent_even_with_a_valid_code(): void
        {
            $GLOBALS['__tfa_user'] = new FakeTfaUser(enabled: true);
            $GLOBALS['__tfa_throttle_left'] = 0;
            $spy = new SpyTwoFactorService(true);
            $surface = new TwoFactorWireSurface($spy, $this->session);

            $surface->disable($this->ctx(['confirmed' => '1', 'code' => '123456']));
            $surface->regenerateRecoveryCodes($this->ctx(['code' => '123456']));

            self::assertFalse($spy->disabled, 'an exhausted 2FA budget must block disable');
            self::assertArrayNotHasKey('2fa_temp_codes', $this->session->all());
        }

        public function test_disable_without_a_valid_code_keeps_2fa(): void
        {
            $GLOBALS['__tfa_user'] = new FakeTfaUser(enabled: true);
            $spy = new SpyTwoFactorService(true);
            $surface = new TwoFactorWireSurface($spy, $this->session);

            $surface->disable($this->ctx(['confirmed' => '1']));
            $surface->disable($this->ctx(['confirmed' => '1', 'code' => '000000']));

            self::assertFalse($spy->disabled, 'a session alone must not disable 2FA');
        }

        public function test_regenerate_recovery_codes_requires_a_valid_code(): void
        {
            $GLOBALS['__tfa_user'] = new FakeTfaUser(enabled: true);
            $surface = $this->surface();

            $surface->regenerateRecoveryCodes($this->ctx(['code' => '000000']));

            self::assertArrayNotHasKey('2fa_temp_codes', $this->session->all());
        }

        public function test_wire_config_has_no_public_native_gate(): void
        {
            $config = self::loadConfigWithoutEnv('config/wire.php', 'WIRE_PUBLIC_NATIVE');

            self::assertIsArray($config);
            self::assertArrayNotHasKey(
                'public_native',
                $config,
                'wire.public_native gate was removed — the 2FA surface is registered whenever 2FA is enabled.',
            );
        }

        public function test_render_fragment_only_answers_its_own_id(): void
        {
            $GLOBALS['__tfa_user'] = new FakeTfaUser();

            // Unknown fragment id -> null (the surface is the allow-list -> 404).
            self::assertNull($this->surface()->renderFragment('not-mine', $this->ctx()));
        }
    }
}
