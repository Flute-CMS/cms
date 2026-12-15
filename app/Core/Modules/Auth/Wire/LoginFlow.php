<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Wire;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\AccessChangedException;
use Flute\Core\Exceptions\AccountNotVerifiedException;
use Flute\Core\Exceptions\ConsentRequiredException;
use Flute\Core\Exceptions\IncorrectPasswordException;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Exceptions\TwoFactorRequiredException;
use Flute\Core\Exceptions\UserNotFoundException;
use Flute\Core\Modules\Auth\Events\LoginValidatingEvent;
use Flute\Core\Modules\Auth\Wire\Concerns\HandlesConsentStep;
use Flute\Core\Services\CaptchaService;
use Flute\Core\Services\TwoFactorService;
use Nette\Schema\ValidationException;

/**
 * Login + 2FA flow (security-critical). Guards: validator, LoginValidatingEvent,
 * captcha, 2FA session keys (2fa_pending_user_id / 2fa_pending_time, 300s TTL),
 * 2fa_verify throttle; the consent step (consent_pending_*, 300s TTL)
 * armed only from a ConsentRequiredException. Both parked steps carry the fingerprint of the
 * password they were reached with and die when it changes. Side effects via protected seams for tests.
 */
class LoginFlow
{
    use HandlesConsentStep;

    /** Redirect delay (ms) on success. */
    public const REDIRECT_DELAY_MS = 1500;

    /** 2FA pending window in seconds. */
    private const TWO_FACTOR_TTL = 300;

    public function __construct(
        private readonly CaptchaService $captcha,
        private readonly TwoFactorService $twoFactor,
    ) {
    }

    /**
     * Whether a 2FA challenge is currently pending for this session. The native
     * surface renders the 2FA step purely from the session (never from client
     * state), so the challenge cannot be skipped or spoofed by the client.
     */
    public function isTwoFactorPending(): bool
    {
        $userId = $this->sessionGet('2fa_pending_user_id');
        $pendingTime = (int) $this->sessionGet('2fa_pending_time', 0);

        return $userId !== null && ( $this->now() - $pendingTime ) <= self::TWO_FACTOR_TTL;
    }

    /**
     * Primary credential step. Guard order: validator → extensions → captcha → authenticate.
     */
    public function login(PageContext $context): ActionResult
    {
        $loginOrEmail = (string) $context->input('loginOrEmail', '');
        $password = (string) $context->input('password', '');
        $rememberMe = filter_var($context->input('rememberMe'), FILTER_VALIDATE_BOOLEAN);

        $validation = $this->validateCredentials($loginOrEmail, $password);
        if ($validation !== null) {
            return $validation;
        }

        $extensions = $this->validateExtensions($loginOrEmail, $password);
        if ($extensions !== null) {
            return $extensions;
        }

        $captcha = $this->validateCaptcha();
        if ($captcha !== null) {
            return $captcha;
        }

        try {
            $this->authenticate([
                'login' => $loginOrEmail,
                'password' => $password,
                'remember_me' => $rememberMe,
            ], $rememberMe);

            return $this->success();
        } catch (TwoFactorRequiredException $e) {
            $this->armTwoFactorChallenge($this->pendingUserIdFrom($e));

            // Re-render the surface so the 2FA step appears (driven by session).
            return ActionResult::make()->reload('form');
        } catch (ConsentRequiredException $e) {
            $this->armConsentChallenge($e->getUser()->id, $rememberMe, passwordProven: true);

            return ActionResult::make()->reload('form');
        } catch (ValidationException $e) {
            $result = ActionResult::make();
            foreach ($e->getMessageObjects() as $error) {
                $result->toast($this->translate($error->code, $error->variables), 'error');
            }

            return $result;
        } catch (AccountNotVerifiedException) {
            return ActionResult::make()->toast($this->translate('auth.account_not_verified'), 'error');
        } catch (UserNotFoundException|IncorrectPasswordException) {
            // Either may be wrong, so both fields turn red; an empty message keeps the text under the password alone.
            return ActionResult::make()->validationErrors([
                'loginOrEmail' => [''],
                'password' => [$this->translate('auth.incorrect_password_or_login')],
            ]);
        } catch (TooManyRequestsException $e) {
            $wait = $e->getEstimatedWaitingTime();

            return ActionResult::make()->toast(
                $wait > 0
                    ? $this->translate('auth.too_many_requests_wait', ['when' => $this->waitPhrase($wait)])
                    : $this->translate('auth.too_many_requests'),
                'error',
            );
        } catch (AccessChangedException) {
            return ActionResult::make()->toast($this->translate('auth.sign_ins_changed'), 'error');
        }
    }

    /** Second step: throttle + session TTL + TOTP/recovery code. */
    public function verifyTwoFactor(PageContext $context): ActionResult
    {
        // A recovery code typed into its own field wins over the six digit slots.
        $recovery = strtoupper(trim((string) $context->input('recoveryCode', '')));
        $code = $recovery !== '' ? $recovery : (string) $context->input('twoFactorCode', '');

        if ($code === '' || mb_strlen($code) < 6 || mb_strlen($code) > 20) {
            return ActionResult::make()->validationErrors([
                'twoFactorCode' => $this->translate('validator.required'),
            ]);
        }

        try {
            $this->throttle();
        } catch (TooManyRequestsException) {
            $this->clearTwoFactorSession();

            return ActionResult::make()->toast($this->translate('auth.too_many_requests'), 'error')->reload('form');
        }

        $sessionUserId = $this->sessionGet('2fa_pending_user_id');
        $pendingTime = (int) $this->sessionGet('2fa_pending_time', 0);

        if (!$sessionUserId || ( $this->now() - $pendingTime ) > self::TWO_FACTOR_TTL) {
            $this->clearTwoFactorSession();

            return ActionResult::make()->toast($this->translate('auth.two_factor.expired'), 'error')->reload('form');
        }

        $userId = (int) $sessionUserId;

        if (!$this->userExists($userId)) {
            return ActionResult::make()->toast($this->translate('auth.errors.user_not_found'), 'error')->reload('form');
        }

        if (!$this->passwordUnchanged($userId, $this->sessionGet(TwoFactorService::PENDING_PASSWORD_KEY))) {
            $this->clearTwoFactorSession();

            return ActionResult::make()->toast($this->translate('auth.two_factor.expired'), 'error')->reload('form');
        }

        if (!$this->verifyTwoFactorCode($userId, $code)) {
            return ActionResult::make()->validationErrors([
                'twoFactorCode' => $this->translate('auth.two_factor.invalid_code'),
            ]);
        }

        $rememberMe = filter_var($context->input('rememberMe'), FILTER_VALIDATE_BOOLEAN);
        $fromSocial = (bool) $this->sessionGet(TwoFactorService::PENDING_SOCIAL_KEY, false);

        try {
            $this->authenticateById($userId, $rememberMe, $fromSocial);
        } catch (ConsentRequiredException) {
            $this->clearTwoFactorSession();
            $this->armConsentChallenge($userId, $rememberMe, $fromSocial, true);

            return ActionResult::make()->reload('form');
        } catch (AccessChangedException) {
            $this->clearTwoFactorSession();

            return ActionResult::make()->toast($this->translate('auth.sign_ins_changed'), 'error')->reload('form');
        }

        return $this->success();
    }

    public function cancelTwoFactor(PageContext $context): ActionResult
    {
        $this->clearTwoFactorSession();

        return ActionResult::make()->reload('form');
    }

    private function validateCredentials(string $loginOrEmail, #[\SensitiveParameter] string $password): ?ActionResult
    {
        $errors = [];

        if (
            $loginOrEmail === ''
            || !preg_match('/^([a-zA-Z0-9._%-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,4})|([a-zA-Z0-9._-]+)$/', $loginOrEmail)
        ) {
            $errors['loginOrEmail'] = $this->translate('validator.required');
        }

        if ($password === '') {
            $errors['password'] = $this->translate('validator.required');
        }

        return $errors === [] ? null : ActionResult::make()->validationErrors($errors);
    }

    private function validateExtensions(string $loginOrEmail, #[\SensitiveParameter] string $password): ?ActionResult
    {
        $event = new LoginValidatingEvent([
            'loginOrEmail' => $loginOrEmail,
            'password' => $password,
        ]);

        $this->dispatch($event, LoginValidatingEvent::NAME);

        if ($event->stopValidation) {
            $result = ActionResult::make();
            if (isset($event->errors['_global'])) {
                $result->toast($event->errors['_global'], 'error');
            }

            return $result;
        }

        if ($event->hasErrors()) {
            $result = ActionResult::make();
            $fieldErrors = [];
            foreach ($event->errors as $field => $message) {
                if ($field === '_global') {
                    $result->toast($message, 'error');
                } else {
                    $fieldErrors[$field] = $message;
                }
            }
            if ($fieldErrors !== []) {
                $result->validationErrors($fieldErrors);
            }

            return $result;
        }

        return null;
    }

    private function validateCaptcha(): ?ActionResult
    {
        if (!$this->captcha->isEnabled('login')) {
            return null;
        }

        $captchaResponse =
            $this->requestInput('g-recaptcha-response') ?? $this->requestInput(
                'h-captcha-response',
            ) ?? $this->requestInput('cf-turnstile-response') ?? $this->requestInput('smart-token');

        if (empty($captchaResponse)) {
            return ActionResult::make()->toast($this->translate('auth.captcha_required'), 'error');
        }

        if (!$this->captcha->verify($captchaResponse, $this->captcha->getType() . ':login')) {
            return ActionResult::make()->toast($this->translate('auth.captcha_invalid'), 'error');
        }

        return null;
    }

    /**
     * Success toast, modal close and delayed redirect; `soft` morphs the body in place (hard reload when htmx is unavailable).
     */
    private function success(): ActionResult
    {
        return ActionResult::make()
            ->toast($this->translate('auth.login_success'), 'success')
            ->closeSurface('auth-modal')
            // No 'url': stay on the page; flute-ui.js soft-refreshes it so the chrome flips without a jump.
            ->event('flute:redirect', [
                'soft' => true,
            ]);
    }

    private function clearTwoFactorSession(): void
    {
        $this->sessionRemove('2fa_pending_user_id');
        $this->sessionRemove('2fa_pending_time');
        $this->sessionRemove(TwoFactorService::PENDING_PASSWORD_KEY);
        $this->sessionRemove(TwoFactorService::PENDING_SOCIAL_KEY);
    }

    /** Arm 2FA challenge: session keys 2fa_pending_user_id + 2fa_pending_time + 2fa_pending_pwd_fp. */
    private function armTwoFactorChallenge(int $userId): void
    {
        $this->sessionSet('2fa_pending_user_id', $userId);
        $this->sessionSet('2fa_pending_time', $this->now());
        $this->sessionSet(TwoFactorService::PENDING_PASSWORD_KEY, $this->passwordFingerprintOf($userId));
        $this->sessionSet(TwoFactorService::PENDING_SOCIAL_KEY, false);
    }

    protected function pendingUserIdFrom(TwoFactorRequiredException $e): int
    {
        return $e->getUser()->id;
    }

    // Overridable in unit tests.

    protected function now(): int
    {
        return time();
    }

    /** "in 10 minutes" in the site's language. */
    protected function waitPhrase(int $seconds): string
    {
        // One "now" for both ends: a second taken between them would print "in 0 seconds".
        $now = carbon();

        return $now
            ->copy()
            ->addSeconds(max(1, $seconds))
            ->diffForHumans($now, \Carbon\CarbonInterface::DIFF_RELATIVE_TO_NOW);
    }

    protected function translate(string $key, array $args = []): string
    {
        return function_exists('__') ? __($key, $args) : $key;
    }

    protected function url(string $path): string
    {
        // url() returns a stringable UrlSupport object, not a string — cast it so
        // the declared return type holds (and the flute:redirect payload is a plain
        // string the JSON event serializer can carry).
        return function_exists('url') ? (string) url($path) : $path;
    }

    protected function requestInput(string $key): mixed
    {
        return function_exists('request') ? request()->input($key) : null;
    }

    protected function sessionGet(string $key, mixed $default = null): mixed
    {
        return function_exists('session') ? session()->get($key, $default) : $default;
    }

    protected function sessionSet(string $key, mixed $value): void
    {
        if (function_exists('session')) {
            session()->set($key, $value);
        }
    }

    protected function sessionRemove(string $key): void
    {
        if (function_exists('session')) {
            session()->remove($key);
        }
    }

    protected function throttle(): void
    {
        if (function_exists('throttler') && function_exists('request')) {
            throttler()->throttle(['action' => '2fa_verify', 'ip' => request()->getClientIp()], 5, 300, 2);

            // Per-account bucket: an attacker rotating IPs must not get a
            // fresh code budget against the same pending user.
            $pendingUserId = (string) $this->sessionGet('2fa_pending_user_id', '');
            if ($pendingUserId !== '') {
                throttler()->throttle(['action' => '2fa_verify_account', 'subject' => $pendingUserId], 10, 300, 2);
            }
        }
    }

    protected function dispatch(object $event, string $name): void
    {
        if (function_exists('events')) {
            events()->dispatch($event, $name);
        }
    }

    protected function authenticate(array $credentials, bool $rememberMe): void
    {
        auth()->authenticate($credentials, $rememberMe);
    }

    protected function authenticateById(int $userId, bool $rememberMe, bool $fromSocial = false): void
    {
        auth()->authenticateById($userId, $rememberMe, $fromSocial, true);
    }

    protected function userExists(int $userId): bool
    {
        return User::findByPK($userId) !== null;
    }

    /** Verify TOTP or recovery code for the pending user (identity from session). */
    protected function verifyTwoFactorCode(int $userId, string $code): bool
    {
        $user = User::findByPK($userId);
        if ($user === null) {
            return false;
        }

        return $this->twoFactor->verifyCode($user, $code) || $this->twoFactor->verifyRecoveryCode($user, $code);
    }
}
