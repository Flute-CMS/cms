<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Wire\Concerns;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\AccountNotVerifiedException;
use Flute\Core\Exceptions\ConsentRequiredException;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Exceptions\TwoFactorRequiredException;
use Flute\Core\Exceptions\UserNotFoundException;
use Flute\Core\Legal\Consents;
use Flute\Core\Modules\Auth\Services\AuthenticationService;

/**
 * "Accept the terms" step of the login flow. State lives in the session only
 * (consent_pending_*), like the 2FA step; the host provides the session/clock seams.
 * A parked login is finished only for the account as it was when it was parked:
 * same password, and no second factor it has not passed.
 */
trait HandlesConsentStep
{
    private const CONSENT_TTL = 300;

    private const CONSENT_USER = 'consent_pending_user_id';
    private const CONSENT_TIME = 'consent_pending_time';
    private const CONSENT_REMEMBER = 'consent_pending_remember';
    private const CONSENT_SOCIAL = 'consent_pending_social';
    private const CONSENT_PASSWORD = 'consent_pending_pwd_fp';
    private const CONSENT_MFA = 'consent_pending_mfa';
    private const CONSENT_PROVED = 'consent_pending_proved';

    /**
     * Park a login that only lacks the acceptance of the legal documents. Call it
     * from the catch of a ConsentRequiredException and nowhere else: that exception
     * is the last login guard. `$mfaPassed` is true only when this very login
     * verified a second-factor code, `$passwordProven` only when it verified the password.
     */
    public function armConsentChallenge(
        int $userId,
        bool $rememberMe = false,
        bool $fromSocial = false,
        bool $mfaPassed = false,
        bool $passwordProven = false,
    ): void {
        $this->sessionSet(self::CONSENT_USER, $userId);
        $this->sessionSet(self::CONSENT_TIME, $this->now());
        $this->sessionSet(self::CONSENT_REMEMBER, $rememberMe);
        $this->sessionSet(self::CONSENT_SOCIAL, $fromSocial);
        $this->sessionSet(self::CONSENT_PASSWORD, $this->passwordFingerprintOf($userId));
        $this->sessionSet(self::CONSENT_MFA, $mfaPassed);
        $this->sessionSet(self::CONSENT_PROVED, $passwordProven);
    }

    public function isConsentPending(): bool
    {
        return (
            $this->sessionGet(self::CONSENT_USER) !== null
            && ( $this->now() - (int) $this->sessionGet(self::CONSENT_TIME, 0) ) <= self::CONSENT_TTL
        );
    }

    /** @return list<string> documents the parked user still has to accept */
    public function pendingConsentDocuments(): array
    {
        return $this->isConsentPending() ? $this->missingConsents((int) $this->sessionGet(self::CONSENT_USER)) : [];
    }

    /** Consent step: the tick is checked and journaled first, the session opens after. */
    public function acceptConsent(PageContext $context): ActionResult
    {
        if (!$this->isConsentPending()) {
            $this->clearConsentSession();

            return ActionResult::make()->toast($this->translate('legal.consent.expired'), 'error')->reload('form');
        }

        $userId = (int) $this->sessionGet(self::CONSENT_USER);
        $rememberMe = (bool) $this->sessionGet(self::CONSENT_REMEMBER, false);
        $fromSocial = (bool) $this->sessionGet(self::CONSENT_SOCIAL, false);
        $mfaPassed = $this->sessionGet(self::CONSENT_MFA) === true;
        $passwordProven = $this->sessionGet(self::CONSENT_PROVED) === true;

        // Before anything is journaled: the tick must not be recorded in the owner's name.
        if (
            !$this->passwordUnchanged($userId, $this->sessionGet(self::CONSENT_PASSWORD))
            || !$mfaPassed && $this->owesSecondFactor($userId)
        ) {
            $this->clearConsentSession();

            return ActionResult::make()->toast($this->translate('legal.consent.expired'), 'error')->reload('form');
        }

        $missing = $this->missingConsents($userId);

        if ($missing !== [] && !filter_var($context->input(Consents::FIELD), FILTER_VALIDATE_BOOLEAN)) {
            return ActionResult::make()->validationErrors([
                Consents::FIELD => $this->translate('legal.consent.required'),
            ]);
        }

        $this->recordConsents($userId, $missing, $fromSocial ? 'social' : 'login');

        try {
            $this->authenticateAfterConsent($userId, $rememberMe, $fromSocial, $mfaPassed, $passwordProven);
        } catch (
            TwoFactorRequiredException|ConsentRequiredException|UserNotFoundException|AccountNotVerifiedException
        ) {
            $this->clearConsentSession();

            return ActionResult::make()->toast($this->translate('legal.consent.expired'), 'error')->reload('form');
        } catch (TooManyRequestsException) {
            // The refused login already cleared the session: show the form that matches it.
            $this->clearConsentSession();

            return ActionResult::make()->toast($this->translate('auth.too_many_requests'), 'error')->reload('form');
        }

        return $this->success();
    }

    public function cancelConsent(PageContext $context): ActionResult
    {
        $this->clearConsentSession();

        return ActionResult::make()->reload('form');
    }

    private function clearConsentSession(): void
    {
        foreach ([
            self::CONSENT_USER,
            self::CONSENT_TIME,
            self::CONSENT_REMEMBER,
            self::CONSENT_SOCIAL,
            self::CONSENT_PASSWORD,
            self::CONSENT_MFA,
            self::CONSENT_PROVED,
        ] as $key) {
            $this->sessionRemove($key);
        }
    }

    /** A park without a fingerprint, or for an account that is gone, never matches. */
    private function passwordUnchanged(int $userId, mixed $parked): bool
    {
        $current = $this->passwordFingerprintOf($userId);

        return is_string($parked) && $current !== null && hash_equals($current, $parked);
    }

    /** Same stamp a session gets at login; null when the account no longer exists. */
    protected function passwordFingerprintOf(int $userId): ?string
    {
        $user = User::findByPK($userId);

        return $user === null ? null : AuthenticationService::passwordFingerprint((string) $user->password);
    }

    protected function owesSecondFactor(int $userId): bool
    {
        return (
            (bool) User::findByPK($userId)?->hasTwoFactorEnabled() && (bool) config('auth.two_factor.enabled', false)
        );
    }

    /** @return list<string> */
    protected function missingConsents(int $userId): array
    {
        $user = User::findByPK($userId);

        return $user === null ? [] : app(Consents::class)->missing($user);
    }

    /** @param list<string> $documents */
    protected function recordConsents(int $userId, array $documents, string $source): void
    {
        $user = User::findByPK($userId);
        if ($user !== null) {
            app(Consents::class)->record($user, $documents, $source);
        }
    }

    protected function authenticateAfterConsent(
        int $userId,
        bool $rememberMe,
        bool $fromSocial,
        bool $mfaPassed,
        bool $passwordProven = false,
    ): void {
        auth()->authenticateById($userId, $rememberMe, $fromSocial, $mfaPassed, $passwordProven);
    }
}
