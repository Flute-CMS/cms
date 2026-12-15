<?php

declare(strict_types = 1);

namespace Flute\Core\Authorization;

use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserSocialNetwork;
use Flute\Core\Exceptions\ElevationRequiredException;
use Flute\Core\Services\AuditLogService;
use Flute\Core\Services\TwoFactorService;
use Throwable;

/**
 * Confirmed login ("sudo"): power actions pass only while the password, or the 2FA code, was proven recently.
 *
 * The session keeps two times: when the credential was last proven ({@see self::PROVED_KEY}: a sign-in that
 * verified it, or {@see self::confirm()}) and when a strict check last passed ({@see self::USED_KEY}). A strict
 * action passes while the later of the two is younger than `auth.elevation_ttl` and the proof itself is younger
 * than `auth.elevation_max`; a moderation action passes while the proof is younger than
 * `auth.elevation_moderation_ttl` (0 = asked like a strict one).
 *
 * Inert unless `config('auth.step_up_enabled')` is true: {@see self::requireElevated()} then never throws.
 */
final class ElevationService
{
    public const PROVED_KEY = 'sudo_proved_at';

    public const USED_KEY = 'sudo_used_at';

    /** The user whose coming social sign-in uses an identity that proves the owner. */
    public const SOCIAL_PROOF_KEY = 'sudo_social_proof';

    /** A confirmation started through a linked sign-in: its provider, the path to return to and when it began. */
    public const SOCIAL_REAUTH_KEY = 'sudo_social_reauth';

    public const SOCIAL_REAUTH_TTL = 600;

    /** The user whose second factor was set up in this session: until the next sign-in it confirms nothing here. */
    public const FRESH_FACTOR_KEY = 'sudo_fresh_factor';

    private const DEFAULT_TTL = 900;

    private const DEFAULT_MAX = 14400;

    private const DEFAULT_MODERATION_TTL = 43200;

    public const TTL_RANGE = [60, 7200];

    public const MAX_LIMIT = 86400;

    public const MODERATION_LIMIT = 604800;

    /** @var callable(string, mixed): mixed */
    private $sessionGet;

    /** @var callable(string, mixed): void */
    private $sessionSet;

    /** @var callable(string): void */
    private $sessionRemove;

    /** @var callable(): ?User */
    private $currentUserResolver;

    /** @var callable(string, mixed): mixed */
    private $configGet;

    /** @var callable(string, string): bool */
    private $passwordVerifier;

    /** @var callable(): int */
    private $now;

    /**
     * @param (callable(string, mixed): mixed)|null   $sessionGet          session read accessor
     * @param (callable(string, mixed): void)|null    $sessionSet          session write accessor
     * @param (callable(string): void)|null           $sessionRemove       session remove accessor
     * @param (callable(): ?User)|null                $currentUserResolver resolves the authenticated user
     * @param (callable(string, mixed): mixed)|null   $configGet           config read accessor
     * @param (callable(string, string): bool)|null   $passwordVerifier    raw-vs-hash password check
     * @param (callable(): int)|null                  $now                 unix time
     */
    public function __construct(
        private TwoFactorService $twoFactorService,
        private AuditLogService $auditLogService,
        ?callable $sessionGet = null,
        ?callable $sessionSet = null,
        ?callable $sessionRemove = null,
        ?callable $currentUserResolver = null,
        ?callable $configGet = null,
        ?callable $passwordVerifier = null,
        ?callable $now = null,
    ) {
        $this->sessionGet =
            $sessionGet
            ?? static fn(string $key, mixed $default): mixed => function_exists('session')
                ? session()->get($key, $default)
                : $default;

        $this->sessionSet = $sessionSet ?? static function (string $key, mixed $value): void {
            if (function_exists('session')) {
                session()->set($key, $value);
            }
        };

        $this->sessionRemove = $sessionRemove ?? static function (string $key): void {
            if (function_exists('session')) {
                session()->remove($key);
            }
        };

        $this->currentUserResolver = $currentUserResolver ?? static function (): ?User {
            if (!function_exists('user')) {
                return null;
            }

            try {
                $current = user()->getCurrentUser();

                return $current instanceof User ? $current : null;
            } catch (Throwable) {
                return null;
            }
        };

        $this->configGet =
            $configGet
            ?? static fn(string $key, mixed $default): mixed => function_exists('config')
                ? config($key, $default)
                : $default;

        $this->passwordVerifier =
            $passwordVerifier ?? static fn(string $password, string $hash): bool => password_verify($password, $hash);

        $this->now = $now ?? time(...);
    }

    /**
     * Whether the step-up subsystem is active. When false the whole feature is
     * inert and {@see self::requireElevated()} is a no-op.
     */
    public function isEnabled(): bool
    {
        return (bool) ( $this->configGet )('auth.step_up_enabled', false);
    }

    /**
     * Re-confirm the CURRENT user with a password and/or a 2FA code and, on
     * success, open the elevation window.
     *
     * No-op when the feature flag is off: no window is opened and no audit row is written.
     */
    public function confirm(#[\SensitiveParameter] ?string $password = null, ?string $twoFactorCode = null): bool
    {
        if (!$this->isEnabled()) {
            return false;
        }

        $user = ( $this->currentUserResolver )();
        if (!$user instanceof User) {
            return false;
        }

        $passwordOk = $this->verifyPassword($user, $password);
        $codeOk = $this->verifyTwoFactor($user, $twoFactorCode);

        // For a 2FA-enrolled user the password is the SAME factor already used
        // at login, so it cannot re-confirm on its own — the second factor must
        // verify. Non-2FA users still step up with the password.
        if ($this->factorConfirms($user)) {
            $confirmed = $codeOk;
        } else {
            $confirmed = $passwordOk;
        }

        if (!$confirmed) {
            return false;
        }

        $this->open();

        $this->auditLogService->record(
            'auth.step_up',
            'user',
            $user->id,
            [
                'until' => $this->elevatedUntil(),
                'via' => $codeOk ? ( $passwordOk ? 'password+2fa' : '2fa' ) : 'password',
            ],
            $user,
        );

        return true;
    }

    /**
     * What the current user must enter to elevate: the 2FA code when enrolled,
     * else the password; 'none' when the account has neither (social-only).
     *
     * @return '2fa'|'password'|'none'
     */
    public function method(): string
    {
        $user = ( $this->currentUserResolver )();

        if (!$user instanceof User) {
            return 'none';
        }

        if ($this->factorConfirms($user)) {
            return '2fa';
        }

        return is_string($user->password) && $user->password !== '' ? 'password' : 'none';
    }

    /**
     * The linked sign-in an account with nothing to re-enter confirms itself through: signing in with it again
     * opens the window. Null when the account has a password or a second factor, or no identity that proves the owner.
     */
    public function socialProvider(): ?string
    {
        $user = ( $this->currentUserResolver )();

        if (!$user instanceof User || $this->method() !== 'none') {
            return null;
        }

        // Asked of the table: the relation on the signed-in user is not always loaded.
        $links = UserSocialNetwork::query()->load('socialNetwork')->where('user_id', $user->id)->fetchAll();

        foreach ($links as $link) {
            if (!$link->linkedSignedIn() && $link->socialNetwork->enabled) {
                return $link->socialNetwork->key;
            }
        }

        return null;
    }

    /**
     * Called by the social sign-in once the provider named the identity. Only one the account had before any
     * signed-in session attached it proves the owner: whoever holds a session can link an identity of their own.
     * Kept until the sign-in completes, past the second-factor and consent steps.
     */
    public function rememberSocialSignIn(int $userId, bool $provesOwner): void
    {
        if ($provesOwner && $userId > 0) {
            ( $this->sessionSet )(self::SOCIAL_PROOF_KEY, $userId);
        } else {
            ( $this->sessionRemove )(self::SOCIAL_PROOF_KEY);
        }
    }

    /**
     * An account without a password has nothing else to re-enter, so a fresh sign-in through an identity that
     * proves the owner is its confirmation; a second factor, when enrolled, was already passed on the way here.
     */
    public function grantAfterSocialSignIn(): void
    {
        $user = ( $this->currentUserResolver )();
        $proof = ( $this->sessionGet )(self::SOCIAL_PROOF_KEY, null);
        ( $this->sessionRemove )(self::SOCIAL_PROOF_KEY);

        if (
            $user instanceof User
            && $proof === $user->id
            && ( !is_string($user->password) || $user->password === '' )
        ) {
            $this->open();
        }
    }

    /**
     * Called when a sign-in completes, with what that very sign-in verified: the account's password, and the
     * second-factor code. The credential {@see self::confirm()} would ask for is the one that counts; a sign-in
     * that verified neither (a remembered device, a mailed or game link) opens nothing.
     */
    public function grantAfterSignIn(bool $password = false, bool $code = false): void
    {
        $user = ( $this->currentUserResolver )();

        if ($user instanceof User && ( $this->factorConfirms($user) ? $code : $password )) {
            $this->open();
        }
    }

    /** A read: nothing is written, so a page may ask as often as it likes. */
    public function isElevated(ElevationClass $class = ElevationClass::Strict): bool
    {
        $proved = $this->timeAt(self::PROVED_KEY);
        if ($proved === null) {
            return false;
        }

        $now = ( $this->now )();
        $moderation = $this->moderationTtl();
        if ($class === ElevationClass::Moderation && $moderation > 0) {
            return ( $now - $proved ) < $moderation;
        }

        return (
            ( $now - max($proved, $this->timeAt(self::USED_KEY) ?? 0) ) < $this->ttl()
            && ( $now - $proved ) < $this->max()
        );
    }

    /**
     * The check of an action about to run. A strict pass restarts the idle time; a refusal and a moderation pass
     * write nothing, so neither can reopen a lapsed strict window. `$account` is the account acted on: an action
     * on one's own account is strict whatever class it asks for.
     */
    public function passes(ElevationClass $class = ElevationClass::Strict, ?int $account = null): bool
    {
        $user = $account === null ? null : ( $this->currentUserResolver )();
        if ($user instanceof User && (int) $user->id === $account) {
            $class = ElevationClass::Strict;
        }

        if (!$this->isElevated($class)) {
            return false;
        }

        if ($class === ElevationClass::Strict || $this->moderationTtl() === 0) {
            ( $this->sessionSet )(self::USED_KEY, ( $this->now )());
        }

        return true;
    }

    /**
     * Throws unless the login is confirmed for the class; a no-op while the feature flag is off.
     *
     * @throws ElevationRequiredException
     */
    public function requireElevated(
        ?string $reason = null,
        ElevationClass $class = ElevationClass::Strict,
        ?int $account = null,
    ): void {
        if ($this->isEnabled() && !$this->passes($class, $account)) {
            throw new ElevationRequiredException(reason: $reason);
        }
    }

    /** Unix time a strict action stops passing unless another one passes first; null when nothing was proven. */
    public function elevatedUntil(): ?int
    {
        $proved = $this->timeAt(self::PROVED_KEY);
        if ($proved === null) {
            return null;
        }

        return min(max($proved, $this->timeAt(self::USED_KEY) ?? 0) + $this->ttl(), $proved + $this->max());
    }

    public function clear(): void
    {
        ( $this->sessionRemove )(self::PROVED_KEY);
        ( $this->sessionRemove )(self::USED_KEY);
    }

    private function open(): void
    {
        ( $this->sessionSet )(self::PROVED_KEY, ( $this->now )());
        ( $this->sessionRemove )(self::USED_KEY);
    }

    /** A stored time; one from the future is no time at all. */
    private function timeAt(string $key): ?int
    {
        $raw = ( $this->sessionGet )($key, null);

        if (!is_int($raw) && !( is_string($raw) && ctype_digit($raw) )) {
            return null;
        }

        return (int) $raw <= ( $this->now )() ? (int) $raw : null;
    }

    private function verifyPassword(User $user, #[\SensitiveParameter] ?string $password): bool
    {
        if ($password === null || $password === '' || $user->password === null || $user->password === '') {
            return false;
        }

        return ( $this->passwordVerifier )($password, $user->password);
    }

    private function verifyTwoFactor(User $user, ?string $code): bool
    {
        if ($code === null || $code === '') {
            return false;
        }

        if (!$this->factorConfirms($user)) {
            return false;
        }

        return $this->twoFactorService->verifyCode($user, $code);
    }

    private function factorConfirms(User $user): bool
    {
        return (
            $this->twoFactorService->isEnabledForUser($user)
            && ( $this->sessionGet )(self::FRESH_FACTOR_KEY, null) !== $user->id
        );
    }

    private function ttl(): int
    {
        $ttl = (int) ( $this->configGet )('auth.elevation_ttl', self::DEFAULT_TTL);

        return $ttl > 0 ? min(max($ttl, self::TTL_RANGE[0]), self::TTL_RANGE[1]) : self::DEFAULT_TTL;
    }

    private function max(): int
    {
        $max = (int) ( $this->configGet )('auth.elevation_max', self::DEFAULT_MAX);

        return min(max($max > 0 ? $max : self::DEFAULT_MAX, $this->ttl()), self::MAX_LIMIT);
    }

    /** 0: a moderation action is asked like a strict one. Never shorter than the strict cap. */
    private function moderationTtl(): int
    {
        $ttl = ( $this->configGet )('auth.elevation_moderation_ttl', self::DEFAULT_MODERATION_TTL);
        $ttl = is_numeric($ttl) ? (int) $ttl : self::DEFAULT_MODERATION_TTL;

        return $ttl <= 0 ? 0 : min(max($ttl, $this->max()), self::MODERATION_LIMIT);
    }
}
