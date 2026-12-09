<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Services;

use Exception;
use Flute\Core\Authorization\ElevationService;
use Flute\Core\Database\Entities\RememberToken;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Repositories\UserRepository;
use Flute\Core\Exceptions\AccountNotVerifiedException;
use Flute\Core\Exceptions\ConsentRequiredException;
use Flute\Core\Exceptions\IncorrectPasswordException;
use Flute\Core\Exceptions\TemporaryUserException;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Exceptions\TwoFactorRequiredException;
use Flute\Core\Exceptions\UserNotFoundException;
use Flute\Core\Modules\Auth\Events\UserAuthenticatingEvent;
use Flute\Core\Modules\Auth\Events\UserLoggedInEvent;
use Flute\Core\Modules\Auth\Events\UserLoggedOutEvent;
use Flute\Core\Modules\Auth\Services\Concerns\ManagesPasswordResets;
use Flute\Core\Modules\Auth\Services\Concerns\ManagesRememberTokens;
use Flute\Core\Modules\Auth\Services\Concerns\ManagesVerificationTokens;
use Flute\Core\Modules\Auth\Services\Concerns\RegistersUsers;
use Flute\Core\Modules\Auth\Services\Concerns\RequiresConsent;
use Flute\Core\Modules\Auth\Services\Support\AuthValidator;
use Flute\Core\Modules\Auth\Services\Support\PasswordGuessBudget;
use Flute\Core\Services\ConfigurationService;
use Flute\Core\Services\CookieService;
use Flute\Core\Support\FluteRequest;
use Nette\Schema\ValidationException;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Throwable;

use function random_bytes;

class AuthenticationService
{
    use ManagesPasswordResets;
    use ManagesRememberTokens;
    use ManagesVerificationTokens;
    use RegistersUsers;
    use RequiresConsent;

    /**
     * Static bcrypt hash (cost 12, matching User::setPassword) verified when
     * the login does not exist, so the response time of the not-found path
     * matches the wrong-password path.
     */
    private const DUMMY_PASSWORD_HASH = '$2y$12$2irzSFx..sJPWMH0oZNCnevgvgcAxwC4iZ5l/6n0YZcaoZlkFOrsm';

    private ?UserRepository $userRepository = null;

    private AuthValidator $validator;

    private ConfigurationService $config;

    private FluteRequest $request;

    private SessionInterface $session;

    private CookieService $cookie;

    public function __construct(
        ConfigurationService $config,
        FluteRequest $request,
        SessionInterface $session,
        CookieService $cookie,
    ) {
        $this->validator = new AuthValidator($config);
        $this->config = $config;
        $this->request = $request;
        $this->session = $session;
        $this->cookie = $cookie;
    }

    /**
     * @param array $credentials The user credentials.
     * @param bool $fromSocial Indicates if authentication is from social network.
     * @throws ValidationException
     * @throws UserNotFoundException
     * @throws IncorrectPasswordException
     * @throws AccountNotVerifiedException
     * @throws TooManyRequestsException
     * @throws TwoFactorRequiredException
     * @throws ConsentRequiredException
     * @return User The authenticated user.
     */
    public function authenticate(#[\SensitiveParameter] array $credentials, bool $fromSocial = false): User
    {
        $user = $this->resolveVerifiedUser($credentials, $fromSocial);

        $this->requireConsent($user);

        $this->setCurrentUser($user);
        app(ElevationService::class)->grantAfterSignIn(password: true);

        logs()->info('auth.login.success', [
            'user_id' => $user->id,
            'ip' => $this->request->getClientIp(),
        ]);

        events()->dispatch(new UserLoggedInEvent($user, FirstLogin::mark($user)), UserLoggedInEvent::NAME);

        return $user;
    }

    /**
     * Verify credentials and run every gate (throttle, timing-safe password check,
     * verified/temporary/2FA guards) WITHOUT touching the web session — the
     * stateless entry point the REST API uses before issuing its own bearer token.
     *
     * @param array $credentials
     * @throws ValidationException
     * @throws UserNotFoundException
     * @throws IncorrectPasswordException
     * @throws AccountNotVerifiedException
     * @throws TemporaryUserException
     * @throws TooManyRequestsException
     * @throws TwoFactorRequiredException
     */
    public function verifyCredentials(#[\SensitiveParameter] array $credentials, bool $fromSocial = false): User
    {
        return $this->resolveVerifiedUser($credentials, $fromSocial);
    }

    /**
     * The shared credential-verification core: everything up to (but not
     * including) establishing a login. Both the session login and the stateless
     * API path run this so their security posture is identical.
     */
    protected function resolveVerifiedUser(#[\SensitiveParameter] array $credentials, bool $fromSocial = false): User
    {
        // Address-wide ceiling sized for a shared NAT (club, dorm); guessing is held per account below.
        $this->throttle('login', 30, 60, 2);

        $validationResult = $this->validator->validateAuth($credentials);
        $this->throttle('login_account', 5, 60, 5, (string) $validationResult->login);

        events()->dispatch(new UserAuthenticatingEvent($credentials), UserAuthenticatingEvent::NAME);

        $user = $this->getUserRepository()->getByEmailOrLogin($validationResult->login);
        $login = (string) $validationResult->login;
        $ip = (string) $this->request->getClientIp();
        $guesses = app(PasswordGuessBudget::class);
        $networkSpent = $guesses->check($login, $user, $ip);
        $strangerPastSpray =
            $user !== null
            && $networkSpent !== null
            && !PasswordGuessBudget::signedInFrom($user->id, PasswordGuessBudget::network($ip));

        if ($user === null || $strangerPastSpray) {
            $this->verifyPassword($validationResult->password, self::DUMMY_PASSWORD_HASH);
            $this->logLoginFailure($user === null ? 'user_not_found' : 'incorrect_password', $login);
            $guesses->spend($login, $user, $ip);

            throw $networkSpent ?? new UserNotFoundException();
        }

        if (empty($user->password) || !$this->verifyPassword($validationResult->password, $user->password)) {
            $this->logLoginFailure('incorrect_password', $login);
            $guesses->spend($login, $user, $ip);

            throw $networkSpent ?? new IncorrectPasswordException();
        }

        $this->rehashPasswordIfNeeded($user, $validationResult->password);

        if (!$fromSocial && !$user->verified && $this->config->get('auth.registration.confirm_email')) {
            email()->sendConfirmation($user);

            throw new AccountNotVerifiedException();
        }

        if ($user->isTemporary()) {
            throw new TemporaryUserException();
        }

        if ($user->hasTwoFactorEnabled() && $this->config->get('auth.two_factor.enabled', false)) {
            throw new TwoFactorRequiredException($user);
        }

        return $user;
    }

    /**
     * Authenticate a user by user ID.
     *
     * Identity is already established by the caller (social provider, verification
     * token, completed 2FA step), so no password is checked here. Every other guard
     * from the password path still applies: an id-based login must not be a way to
     * skip the second factor or to resurrect a temporary user.
     *
     * @param int $userId The user ID.
     * @param bool $fromSocial Indicates if authentication is from social network.
     * @param bool $mfaPassed The caller already verified the second factor.
     * @param bool $passwordProven This sign-in verified the account's password (a step parked after it, a
     *     registration); it opens the confirmed login, so never pass it for a link, a token or a remembered device.
     * @throws UserNotFoundException
     * @throws AccountNotVerifiedException
     * @throws TemporaryUserException
     * @throws TwoFactorRequiredException
     * @throws ConsentRequiredException
     * @throws TooManyRequestsException
     * @return User The authenticated user.
     */
    public function authenticateByUserId(
        int $userId,
        bool $fromSocial = false,
        bool $mfaPassed = false,
        bool $passwordProven = false,
    ): User {
        $this->throttle('login');

        $user = $this->getUserRepository()->findByPK($userId);

        if ($user === null) {
            throw new UserNotFoundException();
        }

        if (!$fromSocial && !$user->verified && $this->config->get('auth.registration.confirm_email')) {
            throw new AccountNotVerifiedException();
        }

        if ($user->isTemporary()) {
            throw new TemporaryUserException();
        }

        if (!$mfaPassed && $user->hasTwoFactorEnabled() && $this->config->get('auth.two_factor.enabled', false)) {
            throw new TwoFactorRequiredException($user);
        }

        if (!$user instanceof User) {
            throw new UserNotFoundException();
        }

        $this->requireConsent($user);

        $this->setCurrentUser($user);

        $elevation = app(ElevationService::class);
        $elevation->grantAfterSignIn(password: $passwordProven, code: $mfaPassed);
        if ($fromSocial) {
            $elevation->grantAfterSocialSignIn();
        }

        events()->dispatch(new UserLoggedInEvent($user, FirstLogin::mark($user)), UserLoggedInEvent::NAME);

        return $user;
    }

    public function logout(): void
    {
        if ($token = $this->cookie->get('remember_token')) {
            $rememberToken = RememberToken::findOne(['token' => hash('sha256', $token)]);

            if ($rememberToken) {
                transaction($rememberToken, 'delete')->run();
            }
        }

        $this->session->clear();
        $this->session->migrate(true);
        $this->cookie->remove('remember_token');

        user()->clearCurrentUser();

        events()->dispatch(new UserLoggedOutEvent(), UserLoggedOutEvent::NAME);
    }

    /**
     * @param string $key The action key.
     * @param int $maxRequest The maximum number of requests allowed.
     * @param int $perMinute The time period in minutes.
     * @param int $burstiness The maximum number of requests in a burst.
     * @throws TooManyRequestsException
     */
    protected function throttle(
        string $key,
        int $maxRequest = 5,
        int $perMinute = 60,
        int $burstiness = 5,
        ?string $subject = null,
    ): void {
        $scope = ['action' => $key, 'ip' => $this->request->getClientIp()];
        if ($subject !== null && $subject !== '') {
            $scope['subject'] = hash('sha256', mb_strtolower(trim($subject)));
        }

        throttler()->throttle($scope, $maxRequest, $perMinute, $burstiness);
    }

    /** Keyed by account name, not address, so rotating IPs buys nothing. */
    protected function throttleSubject(string $key, string $subject, int $max, int $interval): void
    {
        throttler()->throttle(
            ['action' => $key, 'subject' => hash('sha256', mb_strtolower(trim($subject)))],
            $max,
            $interval,
            1,
        );
    }

    /**
     * Failed attempts must leave a brute-force trail beyond throttle buckets.
     */
    protected function logLoginFailure(string $reason, string $login): void
    {
        logs()->warning('auth.login.failed', [
            'reason' => $reason,
            'login' => mb_substr($login, 0, 64),
            'ip' => $this->request->getClientIp(),
        ]);
    }

    /**
     * Transparently migrate stored hashes when the cost/algorithm changes.
     */
    protected function rehashPasswordIfNeeded(User $user, #[\SensitiveParameter] string $plainPassword): void
    {
        if (!password_needs_rehash($user->password, PASSWORD_BCRYPT, ['cost' => 12])) {
            return;
        }

        try {
            $user->setPassword($plainPassword);
            transaction($user)->run();
        } catch (Throwable $e) {
            logs()->warning('auth.password_rehash_failed: ' . $e->getMessage());
        }
    }

    /**
     * @throws Exception
     * @return string The generated token.
     */
    protected function generateRandomToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    protected function getUserRepository(): UserRepository
    {
        if ($this->userRepository === null) {
            /** @var UserRepository $userRepository */
            $userRepository = rep(User::class);
            $this->userRepository = $userRepository;
        }

        return $this->userRepository;
    }

    /**
     * @param string $password The provided password.
     * @param string $hashedPassword The stored hashed password.
     */
    protected function verifyPassword(#[\SensitiveParameter] string $password, string $hashedPassword): bool
    {
        return password_verify($password, $hashedPassword);
    }

    /**
     * HMAC fingerprint of a password hash, kept in the session so a password change also ends live cookie sessions.
     */
    public static function passwordFingerprint(string $passwordHash): string
    {
        return substr(hash_hmac('sha256', $passwordHash, self::hmacKey()), 0, 16);
    }

    /** The site key, or a per-install stand-in while none is configured. */
    public static function hmacKey(): string
    {
        $key = (string) config('app.key');

        if ($key === '' && !self::$keyFallbackWarned) {
            self::$keyFallbackWarned = true;
            logs('security')->warning(
                'app.key is empty: HMAC secrets fall back to a path-derived value that is not secret. Set the site key.',
            );
        }

        return $key !== '' ? $key : hash('sha256', BASE_PATH);
    }

    private static bool $keyFallbackWarned = false;

    protected function setCurrentUser(User $user): void
    {
        $this->session->migrate(true);
        $this->session->remove('auth_token');
        // Whatever an earlier identity of this session confirmed is not this sign-in's.
        app(ElevationService::class)->clear();

        // Bound before the session holds the user: a bind refused by a revocation leaves no signed-in session behind.
        app(SessionDeviceService::class)->bindCurrentSession($user);

        $this->session->set('user_id', $user->id);
        $this->session->set('just_logged_in_at', time());
        $this->session->set('pwd_fp', self::passwordFingerprint((string) $user->password));

        user()->setCurrentUser($user);

        $roleId = config('auth.default_role');

        if ($roleId) {
            try {
                $role = \Flute\Core\Database\Entities\Role::findByPK($roleId);

                if ($role && !$user->hasRole($role->name) && !$user->isTemporary()) {
                    $user->addRole($role);
                    transaction($user)->run();
                }
            } catch (Throwable $e) {
                logs()->warning($e);
            }
        }
    }
}
