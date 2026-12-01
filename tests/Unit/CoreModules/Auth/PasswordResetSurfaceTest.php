<?php

declare(strict_types = 1);

/*
 * Password-reset wire surfaces: action allow-list, captcha gate, anti-enumeration (an unknown user succeeds silently),
 * rate-limit toast, token stage rules. Helpers are stubbed per namespace: no container.
 */

namespace Flute\Core\Modules\Auth\Wire {
    final class ResetTestState
    {
        public static bool $captchaEnabled = false;

        public static bool $captchaVerifyResult = true;

        public static array $captchaInput = [];

        public static bool $validatorResult = true;

        /** @var callable|null */
        public static $resetPassword;

        /** @var callable|null */
        public static $resetPasswordToken;

        public static int $resetPasswordCalls = 0;

        public static int $resetPasswordTokenCalls = 0;

        public static array $flashSuccess = [];

        public static array $flashError = [];

        public static function reset(): void
        {
            self::$captchaEnabled = false;
            self::$captchaVerifyResult = true;
            self::$captchaInput = [];
            self::$validatorResult = true;
            self::$resetPassword = null;
            self::$resetPasswordToken = null;
            self::$resetPasswordCalls = 0;
            self::$resetPasswordTokenCalls = 0;
            self::$flashSuccess = [];
            self::$flashError = [];
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key, array $vars = []): string
        {
            return $key;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(?string $key = null, $default = null)
        {
            return 6; // password min/max length stub
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\is_debug')) {
        function is_debug(): bool
        {
            return false;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\logs')) {
        function logs(): object
        {
            return new class() {
                public function error($e): void
                {
                }
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\url')) {
        function url(string $path = '/'): string
        {
            return $path;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\view')) {
        function view($view = null, $data = []): string
        {
            return '<div>success</div>';
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\validator')) {
        function validator(): object
        {
            return new class() {
                public function validate($values, array $rules): bool
                {
                    return ResetTestState::$validatorResult;
                }
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\request')) {
        function request(): object
        {
            return new class() {
                public function input(string $key)
                {
                    return ResetTestState::$captchaInput[$key] ?? null;
                }
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\flash')) {
        function flash(): object
        {
            return new class() {
                public function success(string $m): void
                {
                    ResetTestState::$flashSuccess[] = $m;
                }

                public function error(string $m): void
                {
                    ResetTestState::$flashError[] = $m;
                }
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\auth')) {
        function auth(): object
        {
            return new class() {
                public function resetPassword(string $loginOrEmail): void
                {
                    ResetTestState::$resetPasswordCalls++;
                    if (ResetTestState::$resetPassword !== null) {
                        ( ResetTestState::$resetPassword )($loginOrEmail);
                    }
                }

                public function resetPasswordToken(string $token, string $password): void
                {
                    ResetTestState::$resetPasswordTokenCalls++;
                    if (ResetTestState::$resetPasswordToken !== null) {
                        ( ResetTestState::$resetPasswordToken )($token, $password);
                    }
                }
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\app')) {
        function app(?string $id = null): object
        {
            return new class() {
                public function isEnabled(string $action): bool
                {
                    return ResetTestState::$captchaEnabled;
                }

                public function getType(): string
                {
                    return 'recaptcha_v2';
                }

                public function verify(string $resp, string $ctx): bool
                {
                    return ResetTestState::$captchaVerifyResult;
                }
            };
        }
    }
}

namespace Flute\Tests\Unit\CoreModules\Auth {
    use Flute\Admin\UI\PageContext;
    use Flute\Core\Exceptions\PasswordResetTokenExpiredException;
    use Flute\Core\Exceptions\PasswordResetTokenNotFoundException;
    use Flute\Core\Exceptions\TooManyRequestsException;
    use Flute\Core\Exceptions\UserNotFoundException;
    use Flute\Core\Modules\Auth\Wire\Honeypot;
    use Flute\Core\Modules\Auth\Wire\PasswordResetSurface;
    use Flute\Core\Modules\Auth\Wire\PasswordResetTokenSurface;
    use Flute\Core\Modules\Auth\Wire\ResetTestState;
    use Flute\Core\Wire\WireEngine;
    use Flute\Tests\Support\FluteTestCase;

    final class PasswordResetSurfaceTest extends FluteTestCase
    {
        protected function setUp(): void
        {
            parent::setUp();
            ResetTestState::reset();
        }

        private function dispatchAction(object $surface, string $action, array $input)
        {
            $context = PageContext::permissive($input);

            return WireEngine::executor()->execute($surface->actions($context), $action, $context);
        }

        private function ops($result): array
        {
            return array_map(static fn($op) => $op['event'], $result->operations());
        }

        /**
         * The token branches redirect via the flute:redirect op; read the URL from its payload.
         */
        private function redirectUrl($result): ?string
        {
            foreach ($result->operations() as $op) {
                if ($op['event'] === 'flute:redirect') {
                    return $op['payload']['url'] ?? null;
                }
            }

            return null;
        }

        public function test_request_surface_exposes_only_reset_action(): void
        {
            $registry = ( new PasswordResetSurface() )->actions(PageContext::permissive());

            self::assertTrue($registry->has('reset'));
            self::assertFalse($registry->has('validator'));
            self::assertFalse($registry->has('render'));
            self::assertCount(1, $registry->all());
        }

        public function test_token_surface_exposes_only_reset_action(): void
        {
            $registry = ( new PasswordResetTokenSurface() )->actions(PageContext::permissive());

            self::assertTrue($registry->has('reset'));
            self::assertFalse($registry->has('validator'));
            self::assertCount(1, $registry->all());
        }

        public function test_request_invalid_input_blocks_and_does_not_send_reset(): void
        {
            ResetTestState::$validatorResult = false;

            $result = $this->dispatchAction(new PasswordResetSurface(), 'reset', ['loginOrEmail' => '']);

            self::assertFalse($result->isOk());
            self::assertContains('flute:form.errors', $this->ops($result));
            self::assertSame(0, ResetTestState::$resetPasswordCalls, 'No reset attempt on invalid input.');
        }

        public function test_request_with_the_hidden_field_filled_answers_as_invalid_input_and_sends_nothing(): void
        {
            $result = $this->dispatchAction(new PasswordResetSurface(), 'reset', [
                'loginOrEmail' => 'someone',
                Honeypot::FIELD => 'https://spam.example',
            ]);

            self::assertFalse($result->isOk());
            self::assertContains('flute:form.errors', $this->ops($result));
            self::assertSame(0, ResetTestState::$resetPasswordCalls);
        }

        public function test_request_missing_captcha_is_rejected_and_skips_reset(): void
        {
            ResetTestState::$validatorResult = true;
            ResetTestState::$captchaEnabled = true;
            ResetTestState::$captchaInput = [];

            $result = $this->dispatchAction(new PasswordResetSurface(), 'reset', ['loginOrEmail' => 'someone']);

            $toast = $result->operations()[0]['payload'] ?? [];
            self::assertSame('auth.captcha_required', $toast['message'] ?? null);
            self::assertSame('error', $toast['type'] ?? null);
            self::assertSame(0, ResetTestState::$resetPasswordCalls);
        }

        public function test_request_invalid_captcha_is_rejected_and_skips_reset(): void
        {
            ResetTestState::$captchaEnabled = true;
            ResetTestState::$captchaInput = ['g-recaptcha-response' => 'tok'];
            ResetTestState::$captchaVerifyResult = false;

            $result = $this->dispatchAction(new PasswordResetSurface(), 'reset', ['loginOrEmail' => 'someone']);

            $toast = $result->operations()[0]['payload'] ?? [];
            self::assertSame('auth.captcha_invalid', $toast['message'] ?? null);
            self::assertSame(0, ResetTestState::$resetPasswordCalls);
        }

        public function test_request_unknown_user_is_silent_noop_and_reports_success(): void
        {
            ResetTestState::$resetPassword = static function (): void {
                throw new UserNotFoundException('nope');
            };

            $result = $this->dispatchAction(new PasswordResetSurface(), 'reset', ['loginOrEmail' => 'ghost']);

            // success path swaps the card; no error toast leaks the user's absence
            self::assertContains('flute:component.replace', $this->ops($result));
            self::assertNotContains('flute:toast', $this->ops($result));
            self::assertSame(1, ResetTestState::$resetPasswordCalls);
        }

        public function test_request_rate_limited_surfaces_too_many_requests(): void
        {
            ResetTestState::$resetPassword = static function (): void {
                throw new TooManyRequestsException('slow down');
            };

            $result = $this->dispatchAction(new PasswordResetSurface(), 'reset', ['loginOrEmail' => 'someone']);

            $toast = $result->operations()[0]['payload'] ?? [];
            self::assertSame('auth.too_many_requests', $toast['message'] ?? null);
        }

        public function test_token_invalid_password_blocks_and_does_not_reset(): void
        {
            ResetTestState::$validatorResult = false;

            $result = $this->dispatchAction(new PasswordResetTokenSurface(), 'reset', [
                'token' => 't',
                'password' => 'x',
                'password_confirmation' => 'y',
            ]);

            self::assertFalse($result->isOk());
            self::assertContains('flute:form.errors', $this->ops($result));
            self::assertSame(0, ResetTestState::$resetPasswordTokenCalls, 'No password change on invalid input.');
        }

        public function test_token_success_redirects_home_and_flashes(): void
        {
            $result = $this->dispatchAction(new PasswordResetTokenSurface(), 'reset', [
                'token' => 'valid-token',
                'password' => 'secret123',
                'password_confirmation' => 'secret123',
            ]);

            self::assertSame('/', $this->redirectUrl($result));
            self::assertContains('auth.reset.success_reset', ResetTestState::$flashSuccess);
            self::assertSame(1, ResetTestState::$resetPasswordTokenCalls);
        }

        public function test_token_expired_redirects_without_setting_password(): void
        {
            ResetTestState::$resetPasswordToken = static function (): void {
                throw new PasswordResetTokenExpiredException('expired');
            };

            $result = $this->dispatchAction(new PasswordResetTokenSurface(), 'reset', [
                'token' => 'old',
                'password' => 'secret123',
                'password_confirmation' => 'secret123',
            ]);

            self::assertSame('/', $this->redirectUrl($result));
            self::assertContains('auth.reset.token_expired', ResetTestState::$flashError);
        }

        public function test_token_not_found_redirects_without_setting_password(): void
        {
            ResetTestState::$resetPasswordToken = static function (): void {
                throw new PasswordResetTokenNotFoundException('missing');
            };

            $result = $this->dispatchAction(new PasswordResetTokenSurface(), 'reset', [
                'token' => 'bogus',
                'password' => 'secret123',
                'password_confirmation' => 'secret123',
            ]);

            self::assertSame('/', $this->redirectUrl($result));
            self::assertContains('auth.reset.token_not_found', ResetTestState::$flashError);
        }
    }
}
