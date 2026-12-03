<?php

declare(strict_types = 1);

/*
 * LoginFlow security controls: credential validation, captcha, 2FA arming/TTL/throttle,
 * guest-only surface, web middleware on /wire. Helpers are stubbed per namespace: no container.
 */

namespace Flute\Core\Modules\Auth\Wire {
    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key, array $args = []): string
        {
            return $key;
        }
    }
}

namespace Flute\Tests\Unit\CoreModules\Auth {
    use Flute\Admin\UI\Action\ActionResult;
    use Flute\Admin\UI\PageContext;
    use Flute\Core\Database\Entities\User;
    use Flute\Core\Exceptions\ConsentRequiredException;
    use Flute\Core\Exceptions\TooManyRequestsException;
    use Flute\Core\Exceptions\TwoFactorRequiredException;
    use Flute\Core\Modules\Auth\Wire\LoginFlow;
    use Flute\Core\Modules\Auth\Wire\LoginWireSurface;
    use Flute\Core\Router\Annotations\Route;
    use Flute\Core\Services\CaptchaService;
    use Flute\Core\Services\TwoFactorService;
    use Flute\Core\Wire\Controllers\WireActionController;
    use Flute\Tests\Support\FluteTestCase;
    use ReflectionMethod;

    final class FakeCaptcha extends CaptchaService
    {
        public function __construct(
            private bool $enabled = false,
            private bool $valid = true,
        ) {
        }

        public function isEnabled(string $action): bool
        {
            return $this->enabled;
        }

        public function getType(): string
        {
            return 'recaptcha';
        }

        public function verify(string $response, string $type): bool
        {
            return $this->valid;
        }
    }

    /** Satisfies the constructor type; verifyTwoFactorCode() is overridden, never called. */
    final class FakeTwoFactor extends TwoFactorService
    {
        public function __construct()
        {
            // bypass parent ConfigurationService dependency
        }
    }

    final class TestableLoginFlow extends LoginFlow
    {
        /** @var array<string, mixed> */
        public array $session = [];

        public bool $authenticated = false;

        public bool $authenticatedById = false;

        public ?bool $authenticatedFromSocial = null;

        public bool $throttleThrows = false;

        public bool $throttleCalled = false;

        /** When >0, authenticate() raises the 2FA challenge for this user id. */
        public int $twoFactorRequiredUserId = 0;

        public int $clock = 1_000_000;

        /** @var array<string, mixed> */
        public array $captchaInputs = [];

        public bool $userExists = true;

        public array $validCodes = ['good-code', 'recover-code'];

        protected function now(): int
        {
            return $this->clock;
        }

        protected function url(string $path): string
        {
            return $path;
        }

        protected function requestInput(string $key): mixed
        {
            return $this->captchaInputs[$key] ?? null;
        }

        protected function sessionGet(string $key, mixed $default = null): mixed
        {
            return $this->session[$key] ?? $default;
        }

        protected function sessionSet(string $key, mixed $value): void
        {
            $this->session[$key] = $value;
        }

        protected function sessionRemove(string $key): void
        {
            unset($this->session[$key]);
        }

        protected function throttle(): void
        {
            $this->throttleCalled = true;
            if ($this->throttleThrows) {
                throw new TooManyRequestsException('too many');
            }
        }

        /** No-op: a listener stopping the login is tested on the booted app. */
        protected function dispatch(object $event, string $name): void
        {
        }

        /** When >0, the last login guard reports missing consent for this user id. */
        public int $consentRequiredUserId = 0;

        /** @var list<string> */
        public array $missingConsents = [];

        /** @var list<array{int, list<string>, string}> */
        public array $recordedConsents = [];

        /** @var list<string> what happened after the tick, in order */
        public array $consentTrail = [];

        /** @var ?array{int, bool, bool} */
        public ?array $loggedInAfterConsent = null;

        public ?bool $passwordProvenAfterConsent = null;

        private function consentRequired(): ConsentRequiredException
        {
            $user = new User();
            $user->id = $this->consentRequiredUserId;

            return new ConsentRequiredException($user, $this->missingConsents);
        }

        protected function missingConsents(int $userId): array
        {
            return $this->missingConsents;
        }

        protected function recordConsents(int $userId, array $documents, string $source): void
        {
            $this->recordedConsents[] = [$userId, $documents, $source];
            $this->consentTrail[] = 'recorded';
        }

        /** Fingerprint of the account's password as it is "now"; null = the account is gone. */
        public ?string $passwordFingerprint = 'fp';

        public bool $owesSecondFactor = false;

        public bool $consentLoginThrottled = false;

        public ?bool $mfaAfterConsent = null;

        protected function passwordFingerprintOf(int $userId): ?string
        {
            return $this->passwordFingerprint;
        }

        protected function owesSecondFactor(int $userId): bool
        {
            return $this->owesSecondFactor;
        }

        protected function authenticateAfterConsent(
            int $userId,
            bool $rememberMe,
            bool $fromSocial,
            bool $mfaPassed,
            bool $passwordProven = false,
        ): void {
            if ($this->consentLoginThrottled) {
                throw new TooManyRequestsException('too many');
            }
            $this->loggedInAfterConsent = [$userId, $rememberMe, $fromSocial];
            $this->passwordProvenAfterConsent = $passwordProven;
            $this->mfaAfterConsent = $mfaPassed;
            $this->consentTrail[] = 'logged in';
        }

        protected function authenticate(array $credentials, bool $rememberMe): void
        {
            if ($this->consentRequiredUserId > 0) {
                throw $this->consentRequired();
            }
            if ($this->twoFactorRequiredUserId > 0) {
                // Skip the User-typed constructor: the test must not instantiate a Cycle entity.
                $ref = new \ReflectionClass(TwoFactorRequiredException::class);
                throw $ref->newInstanceWithoutConstructor();
            }
            $this->authenticated = true;
        }

        protected function pendingUserIdFrom(TwoFactorRequiredException $e): int
        {
            return $this->twoFactorRequiredUserId;
        }

        protected function authenticateById(int $userId, bool $rememberMe, bool $fromSocial = false): void
        {
            if ($this->consentRequiredUserId > 0) {
                throw $this->consentRequired();
            }
            $this->authenticatedById = true;
            $this->authenticatedFromSocial = $fromSocial;
        }

        protected function userExists(int $userId): bool
        {
            return $this->userExists;
        }

        protected function verifyTwoFactorCode(int $userId, string $code): bool
        {
            return in_array($code, $this->validCodes, true);
        }
    }

    final class LoginFlowTest extends FluteTestCase
    {
        private function flow(FakeCaptcha $captcha = null, FakeTwoFactor $tf = null): TestableLoginFlow
        {
            return new TestableLoginFlow($captcha ?? new FakeCaptcha(), $tf ?? new FakeTwoFactor());
        }

        private function ctx(array $input): PageContext
        {
            return PageContext::permissive($input);
        }

        private function operationEvents(ActionResult $r): array
        {
            return array_map(static fn($op) => $op['event'], $r->operations());
        }

        public function test_login_rejects_empty_credentials_without_authenticating(): void
        {
            $flow = $this->flow();

            $result = $flow->login($this->ctx(['loginOrEmail' => '', 'password' => '']));

            self::assertFalse($flow->authenticated, 'authenticate() must not run on invalid input.');
            self::assertFalse($result->isOk());
            self::assertContains('flute:form.errors', $this->operationEvents($result));
        }

        public function test_login_authenticates_on_valid_credentials(): void
        {
            $flow = $this->flow();

            $result = $flow->login($this->ctx([
                'loginOrEmail' => 'admin',
                'password' => 'secret',
            ]));

            self::assertTrue($flow->authenticated);
            self::assertTrue($result->isOk());
            // Success redirects via the generic flute:redirect op.
            self::assertContains('flute:toast', $this->operationEvents($result));
            self::assertContains('flute:surface.close', $this->operationEvents($result));
            self::assertContains('flute:redirect', $this->operationEvents($result));
        }

        public function test_login_blocked_when_captcha_enabled_and_token_missing(): void
        {
            $flow = $this->flow(new FakeCaptcha(enabled: true));

            $result = $flow->login($this->ctx(['loginOrEmail' => 'admin', 'password' => 'secret']));

            self::assertFalse($flow->authenticated, 'captcha gate must block authenticate().');
            self::assertContains('flute:toast', $this->operationEvents($result));
        }

        public function test_login_blocked_when_captcha_token_invalid(): void
        {
            $flow = $this->flow(new FakeCaptcha(enabled: true, valid: false));
            $flow->captchaInputs = ['g-recaptcha-response' => 'tok'];

            $result = $flow->login($this->ctx(['loginOrEmail' => 'admin', 'password' => 'secret']));

            self::assertFalse($flow->authenticated);
            self::assertContains('flute:toast', $this->operationEvents($result));
        }

        public function test_login_passes_when_captcha_enabled_and_token_valid(): void
        {
            $flow = $this->flow(new FakeCaptcha(enabled: true, valid: true));
            $flow->captchaInputs = ['cf-turnstile-response' => 'tok'];

            $result = $flow->login($this->ctx(['loginOrEmail' => 'admin', 'password' => 'secret']));

            self::assertTrue($flow->authenticated);
            self::assertTrue($result->isOk());
        }

        public function test_two_factor_required_arms_session_and_does_not_authenticate(): void
        {
            $flow = $this->flow();
            $flow->twoFactorRequiredUserId = 42;

            $result = $flow->login($this->ctx(['loginOrEmail' => 'admin', 'password' => 'secret']));

            self::assertFalse($flow->authenticated);
            self::assertSame(42, $flow->session['2fa_pending_user_id']);
            self::assertSame($flow->clock, $flow->session['2fa_pending_time']);
            // 2FA step re-renders the form: assert the reload op.
            self::assertContains('flute:component.reload', $this->operationEvents($result));
            self::assertTrue($flow->isTwoFactorPending());
        }

        public function test_verify_two_factor_applies_throttle(): void
        {
            $flow = $this->flow();
            $flow->session = [
                '2fa_pending_user_id' => 7,
                '2fa_pending_time' => $flow->clock,
                '2fa_pending_pwd_fp' => 'fp',
            ];

            $flow->verifyTwoFactor($this->ctx(['twoFactorCode' => 'good-code']));

            self::assertTrue($flow->throttleCalled, '2fa_verify throttle must be applied.');
        }

        public function test_verify_two_factor_blocked_when_throttled(): void
        {
            $flow = $this->flow();
            $flow->throttleThrows = true;
            $flow->session = [
                '2fa_pending_user_id' => 7,
                '2fa_pending_time' => $flow->clock,
                '2fa_pending_pwd_fp' => 'fp',
            ];

            $result = $flow->verifyTwoFactor($this->ctx(['twoFactorCode' => 'good-code']));

            self::assertFalse($flow->authenticatedById, 'throttled 2FA must not authenticate.');
            self::assertArrayNotHasKey('2fa_pending_user_id', $flow->session);
            self::assertContains('flute:toast', $this->operationEvents($result));
        }

        public function test_verify_two_factor_rejects_expired_session(): void
        {
            $flow = $this->flow();
            // 301 s in the past: expired (TTL 300 s).
            $flow->session = [
                '2fa_pending_user_id' => 7,
                '2fa_pending_time' => $flow->clock - 301,
                '2fa_pending_pwd_fp' => 'fp',
            ];

            $result = $flow->verifyTwoFactor($this->ctx(['twoFactorCode' => 'good-code']));

            self::assertFalse($flow->authenticatedById);
            self::assertArrayNotHasKey('2fa_pending_user_id', $flow->session);
            self::assertContains('flute:toast', $this->operationEvents($result));
        }

        public function test_verify_two_factor_rejects_invalid_code(): void
        {
            $flow = $this->flow();
            $flow->session = [
                '2fa_pending_user_id' => 7,
                '2fa_pending_time' => $flow->clock,
                '2fa_pending_pwd_fp' => 'fp',
            ];

            $result = $flow->verifyTwoFactor($this->ctx(['twoFactorCode' => 'wrong-000']));

            self::assertFalse($flow->authenticatedById, 'invalid 2FA code must not authenticate.');
            self::assertFalse($result->isOk());
            self::assertContains('flute:form.errors', $this->operationEvents($result));
        }

        public function test_verify_two_factor_rejects_short_code_before_throttle(): void
        {
            $flow = $this->flow();
            $flow->session = [
                '2fa_pending_user_id' => 7,
                '2fa_pending_time' => $flow->clock,
                '2fa_pending_pwd_fp' => 'fp',
            ];

            $result = $flow->verifyTwoFactor($this->ctx(['twoFactorCode' => '123']));

            self::assertFalse($flow->throttleCalled);
            self::assertFalse($result->isOk());
        }

        public function test_valid_two_factor_authenticates(): void
        {
            $flow = $this->flow();
            $flow->session = [
                '2fa_pending_user_id' => 7,
                '2fa_pending_time' => $flow->clock,
                '2fa_pending_pwd_fp' => 'fp',
            ];

            $result = $flow->verifyTwoFactor($this->ctx(['twoFactorCode' => 'good-code']));

            self::assertTrue($flow->authenticatedById);
            self::assertFalse($flow->authenticatedFromSocial);
            self::assertTrue($result->isOk());
            self::assertContains('flute:surface.close', $this->operationEvents($result));
        }

        public function test_a_second_factor_after_a_social_sign_in_finishes_it_as_social(): void
        {
            $flow = $this->flow();
            $flow->session = [
                '2fa_pending_user_id' => 7,
                '2fa_pending_time' => $flow->clock,
                '2fa_pending_pwd_fp' => 'fp',
                TwoFactorService::PENDING_SOCIAL_KEY => true,
            ];

            $flow->verifyTwoFactor($this->ctx(['twoFactorCode' => 'good-code']));

            self::assertTrue($flow->authenticatedFromSocial);
        }

        public function test_recovery_code_also_authenticates(): void
        {
            $flow = $this->flow();
            $flow->session = [
                '2fa_pending_user_id' => 7,
                '2fa_pending_time' => $flow->clock,
                '2fa_pending_pwd_fp' => 'fp',
            ];

            $flow->verifyTwoFactor($this->ctx(['twoFactorCode' => 'recover-code']));

            self::assertTrue($flow->authenticatedById);
        }

        public function test_cancel_two_factor_clears_session(): void
        {
            $flow = $this->flow();
            $flow->session = [
                '2fa_pending_user_id' => 7,
                '2fa_pending_time' => $flow->clock,
                '2fa_pending_pwd_fp' => 'fp',
            ];

            $flow->cancelTwoFactor($this->ctx([]));

            self::assertArrayNotHasKey('2fa_pending_user_id', $flow->session);
            self::assertArrayNotHasKey('2fa_pending_time', $flow->session);
        }

        public function test_surface_exposes_exactly_the_three_actions(): void
        {
            $surface = new LoginWireSurface($this->flow());

            self::assertSame('auth.login', $surface->id());

            $registry = $surface->actions($this->ctx([]));
            self::assertTrue($registry->has('login'));
            self::assertTrue($registry->has('verifyTwoFactor'));
            self::assertTrue($registry->has('cancelTwoFactor'));
            self::assertNull($registry->get('verifyRecoveryCode'), 'no path to an unregistered action.');
        }

        public function test_action_route_is_bound_to_web_middleware_for_csrf_and_throttle(): void
        {
            $method = new ReflectionMethod(WireActionController::class, 'dispatch');
            $attributes = $method->getAttributes(Route::class);

            self::assertNotEmpty($attributes);
            $route = $attributes[0]->newInstance();

            self::assertContains('POST', $route->getMethods());
            // `web` is ['csrf','throttle']: the /wire login POST gets CSRF and rate limiting.
            self::assertContains('web', (array) $route->getMiddleware());
        }

        public function test_missing_consent_parks_the_login_instead_of_opening_a_session(): void
        {
            $flow = $this->flow();
            $flow->consentRequiredUserId = 7;
            $flow->missingConsents = ['terms'];

            $result = $flow->login($this->ctx([
                'loginOrEmail' => 'admin',
                'password' => 'secret',
                'rememberMe' => '1',
            ]));

            self::assertFalse($flow->authenticated);
            self::assertTrue($flow->isConsentPending());
            self::assertSame(['terms'], $flow->pendingConsentDocuments());
            self::assertSame(7, $flow->session['consent_pending_user_id']);
            self::assertTrue($flow->session['consent_pending_remember']);
            self::assertTrue($flow->session['consent_pending_proved'], 'the password was verified in this request');
            self::assertFalse($flow->isTwoFactorPending());

            $flow->acceptConsent($this->ctx(['legal_consent' => '1']));
            self::assertTrue($flow->passwordProvenAfterConsent);
            self::assertContains('flute:component.reload', $this->operationEvents($result));
        }

        public function test_consent_step_refuses_without_the_tick_and_records_nothing(): void
        {
            $flow = $this->flow();
            $flow->missingConsents = ['terms', 'privacy'];
            $flow->armConsentChallenge(7);

            $result = $flow->acceptConsent($this->ctx([]));

            self::assertFalse($result->isOk());
            self::assertContains('flute:form.errors', $this->operationEvents($result));
            self::assertSame([], $flow->recordedConsents);
            self::assertNull($flow->loggedInAfterConsent);
            self::assertTrue($flow->isConsentPending(), 'the step stays open for another try');
        }

        public function test_consent_is_recorded_before_the_session_opens(): void
        {
            $flow = $this->flow();
            $flow->missingConsents = ['terms', 'privacy'];
            $flow->armConsentChallenge(7, true);

            $result = $flow->acceptConsent($this->ctx(['legal_consent' => '1']));

            self::assertTrue($result->isOk());
            self::assertSame([[7, ['terms', 'privacy'], 'login']], $flow->recordedConsents);
            self::assertSame([7, true, false], $flow->loggedInAfterConsent);
            self::assertFalse($flow->passwordProvenAfterConsent, 'a park that verified no password proves none');
            self::assertSame(['recorded', 'logged in'], $flow->consentTrail);
            self::assertContains('flute:redirect', $this->operationEvents($result));
        }

        public function test_consent_after_a_social_sign_in_is_journaled_as_social(): void
        {
            $flow = $this->flow();
            $flow->missingConsents = ['terms'];
            $flow->armConsentChallenge(7, false, true);

            $flow->acceptConsent($this->ctx(['legal_consent' => 'on']));

            self::assertSame([[7, ['terms'], 'social']], $flow->recordedConsents);
            self::assertSame([7, false, true], $flow->loggedInAfterConsent);
        }

        public function test_consent_step_cannot_be_entered_from_the_client(): void
        {
            $flow = $this->flow();
            $flow->missingConsents = ['terms'];

            $result = $flow->acceptConsent($this->ctx(['legal_consent' => '1', 'consent_pending_user_id' => 1]));

            self::assertFalse($flow->isConsentPending());
            self::assertNull($flow->loggedInAfterConsent, 'no parked login in the session, nobody is logged in');
            self::assertSame([], $flow->recordedConsents);
            self::assertContains('flute:component.reload', $this->operationEvents($result));
        }

        public function test_consent_step_expires(): void
        {
            $flow = $this->flow();
            $flow->missingConsents = ['terms'];
            $flow->armConsentChallenge(7);
            $flow->clock += 901;

            $flow->acceptConsent($this->ctx(['legal_consent' => '1']));

            self::assertNull($flow->loggedInAfterConsent);
            self::assertSame([], $flow->recordedConsents);
            self::assertArrayNotHasKey('consent_pending_user_id', $flow->session);
        }

        public function test_cancelling_the_consent_step_forgets_the_parked_login(): void
        {
            $flow = $this->flow();
            $flow->armConsentChallenge(7);

            $flow->cancelConsent($this->ctx([]));

            self::assertFalse($flow->isConsentPending());
            self::assertArrayNotHasKey('consent_pending_user_id', $flow->session);
        }

        public function test_second_factor_comes_first_and_then_hands_over_to_the_consent_step(): void
        {
            $flow = $this->flow();
            $flow->session['2fa_pending_user_id'] = 7;
            $flow->session['2fa_pending_time'] = $flow->clock;
            $flow->session['2fa_pending_pwd_fp'] = 'fp';
            $flow->consentRequiredUserId = 7;
            $flow->missingConsents = ['terms'];

            $result = $flow->verifyTwoFactor($this->ctx(['twoFactorCode' => 'good-code']));

            self::assertFalse($flow->authenticatedById);
            self::assertFalse($flow->isTwoFactorPending());
            self::assertTrue($flow->isConsentPending());
            self::assertContains('flute:component.reload', $this->operationEvents($result));
        }

        public function test_a_parked_login_dies_with_the_password_it_was_made_with(): void
        {
            $flow = $this->flow();
            $flow->missingConsents = ['terms'];
            $flow->armConsentChallenge(7, true);
            $flow->passwordFingerprint = 'changed';

            $result = $flow->acceptConsent($this->ctx(['legal_consent' => '1']));

            self::assertNull($flow->loggedInAfterConsent);
            self::assertSame([], $flow->recordedConsents, 'nobody consents in the owner\'s name');
            self::assertFalse($flow->isConsentPending());
            self::assertContains('flute:component.reload', $this->operationEvents($result));
        }

        public function test_a_parked_login_without_a_fingerprint_is_refused(): void
        {
            $flow = $this->flow();
            $flow->missingConsents = ['terms'];
            $flow->session = ['consent_pending_user_id' => 7, 'consent_pending_time' => $flow->clock];

            $flow->acceptConsent($this->ctx(['legal_consent' => '1']));

            self::assertNull($flow->loggedInAfterConsent);
            self::assertSame([], $flow->recordedConsents);
        }

        public function test_a_second_factor_enabled_while_parked_is_not_skipped(): void
        {
            $flow = $this->flow();
            $flow->missingConsents = ['terms'];
            $flow->armConsentChallenge(7, true);
            $flow->owesSecondFactor = true;

            $result = $flow->acceptConsent($this->ctx(['legal_consent' => '1']));

            self::assertNull($flow->loggedInAfterConsent);
            self::assertSame([], $flow->recordedConsents);
            self::assertFalse($flow->isConsentPending());
            self::assertContains('flute:component.reload', $this->operationEvents($result));
        }

        public function test_only_a_login_that_passed_the_second_factor_is_finished_as_such(): void
        {
            $flow = $this->flow();
            $flow->missingConsents = ['terms'];
            $flow->armConsentChallenge(7);
            $flow->acceptConsent($this->ctx(['legal_consent' => '1']));
            self::assertFalse($flow->mfaAfterConsent, 'a password-only login claims no second factor');

            $flow = $this->flow();
            $flow->session = [
                '2fa_pending_user_id' => 7,
                '2fa_pending_time' => $flow->clock,
                '2fa_pending_pwd_fp' => 'fp',
            ];
            $flow->consentRequiredUserId = 7;
            $flow->missingConsents = ['terms'];
            $flow->verifyTwoFactor($this->ctx(['twoFactorCode' => 'good-code']));
            $flow->owesSecondFactor = true;

            $flow->acceptConsent($this->ctx(['legal_consent' => '1']));

            self::assertSame([7, false, false], $flow->loggedInAfterConsent);
            self::assertTrue($flow->mfaAfterConsent);
        }

        public function test_consent_step_lives_as_long_as_the_second_factor_step(): void
        {
            $flow = $this->flow();
            $flow->armConsentChallenge(7);

            $flow->clock += 300;
            self::assertTrue($flow->isConsentPending());
            $flow->clock += 1;
            self::assertFalse($flow->isConsentPending());
        }

        public function test_a_throttled_consent_step_returns_to_the_login_form(): void
        {
            $flow = $this->flow();
            $flow->missingConsents = ['terms'];
            $flow->armConsentChallenge(7);
            $flow->consentLoginThrottled = true;

            $result = $flow->acceptConsent($this->ctx(['legal_consent' => '1']));

            self::assertNull($flow->loggedInAfterConsent);
            self::assertFalse($flow->isConsentPending(), 'the session was already cleared by the refused login');
            self::assertContains('flute:component.reload', $this->operationEvents($result));
        }

        public function test_a_pending_second_factor_dies_with_the_password_it_was_made_with(): void
        {
            $flow = $this->flow();
            $flow->twoFactorRequiredUserId = 42;
            $flow->login($this->ctx(['loginOrEmail' => 'admin', 'password' => 'secret']));
            self::assertSame('fp', $flow->session['2fa_pending_pwd_fp']);
            $flow->passwordFingerprint = 'changed';

            $result = $flow->verifyTwoFactor($this->ctx(['twoFactorCode' => 'good-code']));

            self::assertFalse($flow->authenticatedById);
            self::assertFalse($flow->isTwoFactorPending());
            self::assertArrayNotHasKey('mfa_passed', $flow->session);
            self::assertContains('flute:component.reload', $this->operationEvents($result));
        }

        public function test_surface_offers_the_consent_actions(): void
        {
            $registry = ( new LoginWireSurface($this->flow()) )->actions($this->ctx([]));

            self::assertNotNull($registry->get('acceptConsent'));
            self::assertNotNull($registry->get('cancelConsent'));
        }
    }
}
