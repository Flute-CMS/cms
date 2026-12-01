<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Services\Concerns;

use Flute\Core\Authorization\ElevationService;
use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\DuplicateEmailException;
use Flute\Core\Exceptions\DuplicateLoginException;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Modules\Auth\Events\UserRegisteredEvent;
use Flute\Core\Modules\Auth\Events\UserRegisteringEvent;
use Nette\Schema\ValidationException;
use Throwable;

/**
 * Registration flow; the host provides $config, $validator, throttle(), setCurrentUser() and getUserRepository().
 */
trait RegistersUsers
{
    use KnowsSpokenLocale;

    /**
     * @param array $credentials The user data.
     * @param bool $establishSession Log the new user into the web session. The
     *     stateless REST API passes false: it mints a bearer token instead, and a
     *     session written from a CSRF-exempt /api/v1 POST is a login-CSRF vector.
     * @throws DuplicateEmailException
     * @throws DuplicateLoginException
     * @throws ValidationException
     * @throws TooManyRequestsException
     * @return User The registered user.
     */
    public function register(#[\SensitiveParameter] array $credentials, bool $establishSession = true): User
    {
        $this->throttle('register');

        $validationResult = $this->validator->validateRegistration($credentials);

        $this->checkUserDuplicity($validationResult->email, $validationResult->login);

        $user = $this->createNewUser($validationResult);

        events()->dispatch(new UserRegisteringEvent($user, $credentials), UserRegisteringEvent::NAME);

        if ($establishSession && !$this->config->get('auth.registration.confirm_email')) {
            $this->setCurrentUser($user);
            app(ElevationService::class)->grantAfterSignIn(password: true);
        }

        events()->dispatch(new UserRegisteredEvent($user), UserRegisteredEvent::NAME);

        return $user;
    }

    /**
     * @param string $email The user's email.
     * @param string $login The user's login.
     * @throws DuplicateEmailException
     * @throws DuplicateLoginException
     */
    private function checkUserDuplicity(string $email, string $login): void
    {
        if ($this->getUserRepository()->isTaken('email', $email)) {
            throw new DuplicateEmailException();
        }

        if ($this->getUserRepository()->isTaken('login', $login)) {
            throw new DuplicateLoginException();
        }
    }

    /**
     * @param object{email: string, login: string, name: string, password: string} $userData
     * @throws Throwable
     * @return User The created user entity.
     */
    private function createNewUser(object $userData): User
    {
        $user = new User();
        $user->email = $userData->email;
        $user->login = $userData->login;
        $user->name = $userData->name;
        $user->avatar = $this->config->get('profile.default_avatar');
        $user->banner = $this->config->get('profile.default_banner');
        $user->verified = !$this->config->get('auth.registration.confirm_email');
        $user->locale = $this->spokenLocale();

        $user->setPassword($userData->password);

        try {
            transaction($user)->run();
        } catch (Throwable $e) {
            // Unique-index race with a concurrent signup: re-run the duplicate
            // check so the caller gets the same friendly exception as the
            // pre-check instead of a raw constraint violation.
            $this->checkUserDuplicity($userData->email, $userData->login);

            throw $e;
        }

        return $user;
    }
}
