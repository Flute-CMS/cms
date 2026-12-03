<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Services;

use Cycle\Database\Driver\DriverInterface;
use Exception;
use Flute\Core\Api\Auth\PersonalAccessTokenService;
use Flute\Core\Authorization\ElevationService;
use Flute\Core\Database\Entities\PasswordResetToken;
use Flute\Core\Database\Entities\RememberToken;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\VerificationToken;
use Flute\Core\Events\SignInsRevokedEvent;
use Flute\Core\Exceptions\AccountNotVerifiedException;
use Flute\Core\Exceptions\ConsentRequiredException;
use Flute\Core\Exceptions\IncorrectPasswordException;
use Flute\Core\Exceptions\PasswordResetTokenExpiredException;
use Flute\Core\Exceptions\PasswordResetTokenNotFoundException;
use Flute\Core\Exceptions\TemporaryUserException;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Exceptions\TwoFactorRequiredException;
use Flute\Core\Exceptions\UserNotFoundException;
use Flute\Core\Modules\Auth\Wire\LoginFlow;
use Flute\Core\Router\Contracts\RouterInterface;
use LogicException;
use Throwable;

class AuthService
{
    /** @var array<string, true> */
    private static array $carried = [];

    protected AuthenticationService $auth;

    protected RouterInterface $dispatcher;

    /**
     * @param AuthenticationService $authenticationService Instance of AuthenticationService
     */
    public function __construct(AuthenticationService $authenticationService, RouterInterface $routeDispatcher)
    {
        $this->auth = $authenticationService;
        $this->dispatcher = $routeDispatcher;
    }

    public function logout(): void
    {
        $this->auth->logout();
    }

    /**
     * A session key of a guest that a sign-in keeps: what the visitor gathered before the account (a cart).
     * Never a proof of identity or a right: whoever planted the session would hand it to the account.
     */
    public static function carry(string $key): void
    {
        self::$carried[$key] = true;
    }

    /** A sign-in starts from an emptied session; only the carried keys and those named here outlive it. */
    private function startOver(string ...$keep): void
    {
        $kept = [];
        foreach ([...$keep, ...array_keys(self::$carried)] as $key) {
            $kept[$key] = session()->get($key);
        }
        $this->logout();
        foreach ($kept as $key => $value) {
            if ($value !== null && $value !== '' && $value !== []) {
                session()->set($key, $value);
            }
        }
    }

    /**
     * Authenticates a user with provided credentials.
     * If successful, sets the user session and, if 'remember' is true, creates a remember token.
     *
     * @param array $credentials User credentials.
     * @param bool $remember Flag indicating if remember token should be created.
     * @param bool $fromSocial Flag indicating if authentication is from social network.
     *
     * @throws UserNotFoundException If the user is not found.
     * @throws IncorrectPasswordException If the password is incorrect.
     * @throws TooManyRequestsException If too many requests were made.
     *
     * @return User Authentication result.
     */
    public function authenticate(
        #[\SensitiveParameter]
        array $credentials,
        bool $remember = false,
        bool $fromSocial = false,
    ): User {
        $this->startOver('auth_token');

        $authResult = $this->auth->authenticate($credentials, $fromSocial);

        if ($remember) {
            $this->auth->createRememberToken($authResult, !$authResult->hasTwoFactorEnabled());
        }

        return $authResult;
    }

    /**
     * Authenticate user by userId.
     *
     * @param bool $fromSocial Flag indicating if authentication is from social network.
     *
     * @throws UserNotFoundException If the user is not found.
     * @throws AccountNotVerifiedException
     * @throws TemporaryUserException
     * @throws TwoFactorRequiredException
     * @throws ConsentRequiredException
     * @throws TooManyRequestsException
     */
    public function authenticateById(
        int $userId,
        bool $remember = false,
        bool $fromSocial = false,
        bool $mfaPassed = false,
        bool $passwordProven = false,
    ): User {
        // What the social provider proved about the identity outlives the sign-out that starts this sign-in.
        $this->startOver(ElevationService::SOCIAL_PROOF_KEY);

        $authResult = $this->auth->authenticateByUserId($userId, $fromSocial, $mfaPassed, $passwordProven);

        if ($remember) {
            $this->auth->createRememberToken($authResult, $mfaPassed || !$authResult->hasTwoFactorEnabled());
        }

        return $authResult;
    }

    /**
     * Register a user with provided credentials.
     * If successful, sets the user session and, if 'remember' is true, creates a remember token.
     * Does not set session or create token if email confirmation is required.
     *
     * @param array $credentials User credentials.
     * @param bool $remember Flag indicating if remember token should be created.
     *
     * @throws TooManyRequestsException
     * @return User Registration result.
     */
    public function register(#[\SensitiveParameter] array $credentials, bool $remember = false): User
    {
        $this->startOver();

        $registerResult = $this->auth->register($credentials);

        if ($remember && !app('auth.registration.confirm_email')) {
            $this->auth->createRememberToken($registerResult, true);
        }

        return $registerResult;
    }

    /**
     * @param string $loginOrEmail User's login or email.
     *
     * @throws UserNotFoundException
     * @throws TooManyRequestsException
     * @return PasswordResetToken The result of creating password reset token.
     */
    public function resetPassword(string $loginOrEmail): PasswordResetToken
    {
        return $this->auth->createPasswordResetToken($loginOrEmail);
    }

    /**
     * @param string $token Password reset token.
     *
     * @throws PasswordResetTokenNotFoundException If the token is not found.
     */
    public function checkPasswordResetToken(string $token): object
    {
        return $this->auth->checkPasswordResetToken($token);
    }

    /**
     * @param string $token Password reset token.
     * @param string $newPassword new password.
     *
     * @throws PasswordResetTokenExpiredException
     */
    public function resetPasswordToken(
        #[\SensitiveParameter]
        string $token,
        #[\SensitiveParameter]
        string $newPassword,
    ): void {
        $this->auth->resetPassword($token, $newPassword);
    }

    /**
     * Enforces the server-side TTL (the cookie lifetime alone is client-
     * controlled) and slides lastUsedAt so an active device stays logged in
     * while a stolen value captured from a dormant device eventually dies.
     *
     * @throws Exception
     */
    public function getInfoFromToken(string $token): RememberToken
    {
        $rememberToken = RememberToken::query()
            ->load(['user', 'user.roles', 'userDevice'])
            ->fetchOne(['token' => hash('sha256', $token)]);

        if (!$rememberToken) {
            throw new Exception('No remember token found for supplied cookie');
        }

        $ttl = (int) config('auth.remember_me_duration') ?: 2592000;

        if (( $rememberToken->lastUsedAt->getTimestamp() + $ttl ) < time()) {
            transaction($rememberToken, 'delete')->run();

            throw new Exception('Remember token has expired');
        }

        if (( time() - $rememberToken->lastUsedAt->getTimestamp() ) > 1800) {
            try {
                $rememberToken->lastUsedAt = new \DateTimeImmutable();
                transaction($rememberToken)->run();
            } catch (Throwable $e) {
                logs()->warning('auth.remember_token.touch_failed: ' . $e->getMessage());
            }
        }

        return $rememberToken;
    }

    /**
     * @throws Throwable
     * @return void
     */
    public function deleteAuthToken(string $token)
    {
        $token = RememberToken::findOne(['token' => hash('sha256', $token)]);

        $token && transaction($token, 'delete')->run();
    }

    /**
     * Ends everything that can act as the user: sessions with their remembered devices, personal and OAuth access
     * tokens, OAuth refresh tokens, unspent authorization codes and every link mailed to the account (password reset,
     * address confirmation). `$keepThisSession` spares the calling session when it is the user's own, `$keepTokenId`
     * the API token making the call with its refresh token. Then {@see SignInsRevokedEvent} is dispatched.
     *
     * @throws LogicException inside a database transaction: listeners must not act on a revocation that can roll back
     * @return int number of ended sessions
     */
    public function revokeSignIns(User $user, bool $keepThisSession = false, ?int $keepTokenId = null): int
    {
        if (db()->getDriver()->getTransactionLevel() > 0) {
            throw new LogicException('Sign-ins are revoked after the change commits, not inside a transaction.');
        }

        // The bump comes first and holds the account row until the deletes commit: an exchange that stores a
        // credential re-reads the version under that lock, so it either lands before these deletes or is refused.
        // Read committed: a session touched by another request meanwhile is still deleted, not refused as changed.
        $ended = db()->transaction(function () use ($user, $keepThisSession, $keepTokenId): int {
            AccessVersion::bump($user->id);

            $devices = app(SessionDeviceService::class);
            $ended = $devices->endAll($user, $keepThisSession ? $devices->currentDeviceId() : null);

            db()->delete('oauth_auth_codes', ['user_id' => $user->id])->run();
            $refresh = db()->delete('oauth_refresh_tokens')->where('user_id', $user->id);
            if ($keepTokenId !== null) {
                $refresh->where(static function ($query) use ($keepTokenId): void {
                    $query->where('access_token_id', null)->orWhere('access_token_id', '!=', $keepTokenId);
                });
            }
            $refresh->run();
            app(PersonalAccessTokenService::class)->revokeAll($user, $keepTokenId);
            db()->delete('password_reset_tokens', ['user_id' => $user->id])->run();
            $this->revokeVerificationTokens($user);

            return $ended;
        }, DriverInterface::ISOLATION_READ_COMMITTED);
        AccessVersion::reload($user);

        try {
            events()->dispatch(new SignInsRevokedEvent($user), SignInsRevokedEvent::NAME);
        } catch (Throwable $e) {
            logs()->error('Sign-ins revoked listener failed: ' . $e->getMessage(), ['exception' => $e]);
        }

        return $ended;
    }

    /**
     * Saves a new password (`$save`) under the account row's lock: of two changes that checked the same state, the second
     * is refused and writes nothing.
     *
     * @param callable(): void $save
     * @throws \Flute\Core\Exceptions\AccessChangedException
     */
    public function claimCredentialChange(User $user, callable $save): void
    {
        AccessVersion::claim($user, $save);
    }

    public function revokeVerificationTokens(User $user): void
    {
        foreach (VerificationToken::findAll(['user_id' => $user->id]) as $token) {
            transaction($token, 'delete')->run();
        }
    }

    /**
     * @param string $token The verification token.
     * @throws AccountNotVerifiedException If the token does not match or is expired.
     */
    public function verify(string $token): bool
    {
        $user = $this->auth->verifyUser($token);

        if (!user()->isLoggedIn()) {
            try {
                $this->auth->authenticateByUserId($user->id);
            } catch (ConsentRequiredException) {
                app(LoginFlow::class)->armConsentChallenge($user->id);

                return true;
            } catch (TwoFactorRequiredException|TemporaryUserException) {
                // The address is confirmed either way; a second factor
                // or a temporary account still has to go through the login page.
                return true;
            }

            return true;
        }

        return false;
    }

    /**
     * @param User $user The user for whom the verification token is to be created.
     *
     * @return VerificationToken The created verification token.
     */
    public function createVerificationToken(User $user, ?string $newEmail = null): VerificationToken
    {
        return $this->auth->createVerificationToken($user, $newEmail);
    }
}
