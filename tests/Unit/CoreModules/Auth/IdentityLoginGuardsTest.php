<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Auth;

use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Repositories\UserRepository;
use Flute\Core\Exceptions\AccountNotVerifiedException;
use Flute\Core\Exceptions\TemporaryUserException;
use Flute\Core\Exceptions\TwoFactorRequiredException;
use Flute\Core\Modules\Auth\Services\AuthenticationService;
use Flute\Core\Modules\Auth\Services\FirstLogin;
use Flute\Core\Services\ConfigurationService;
use Flute\Tests\Support\FluteTestCase;
use ReflectionProperty;

/**
 * Identity login must pass the same guards as password login. authenticateByUserId() opens a session without a password
 * (social providers, the e-mail link, the finished 2FA step); checking only `verified` let it skip 2FA and the temporary-account guard.
 */
final class IdentityLoginGuardsTest extends FluteTestCase
{
    /** @var list<string> */
    public static array $throttled = [];

    public function test_two_factor_user_cannot_be_logged_in_by_id(): void
    {
        $service = $this->makeService($this->makeUser(twoFactor: true));

        $this->expectException(TwoFactorRequiredException::class);

        $service->authenticateByUserId(1);
    }

    public function test_two_factor_user_is_logged_in_once_the_factor_is_verified(): void
    {
        $user = $this->makeUser(twoFactor: true);
        $service = $this->makeService($user);

        $result = $service->authenticateByUserId(1, mfaPassed: true);

        self::assertSame($user, $result);
        self::assertSame($user, $service->loggedIn, 'the completed 2FA step must still be able to log the user in');
    }

    public function test_social_login_does_not_bypass_the_second_factor(): void
    {
        $service = $this->makeService($this->makeUser(twoFactor: true));

        $this->expectException(TwoFactorRequiredException::class);

        $service->authenticateByUserId(1, fromSocial: true);
    }

    public function test_temporary_user_cannot_be_logged_in_by_id(): void
    {
        $service = $this->makeService($this->makeUser(temporary: true));

        $this->expectException(TemporaryUserException::class);

        $service->authenticateByUserId(1);
    }

    public function test_plain_user_is_logged_in(): void
    {
        $user = $this->makeUser();
        $service = $this->makeService($user);

        self::assertSame($user, $service->authenticateByUserId(1));
        self::assertSame($user, $service->loggedIn);
    }

    public function test_an_unconfirmed_address_is_refused_only_where_the_site_asks_for_confirmation(): void
    {
        $confirm = ['auth.registration.confirm_email' => true];

        try {
            $this->makeService($this->makeUser(verified: false), $confirm)->authenticateByUserId(1);
            self::fail('an unconfirmed address opened a session');
        } catch (AccountNotVerifiedException) {
            $this->addToAssertionCount(1);
        }

        $social = $this->makeService($this->makeUser(verified: false), $confirm);
        self::assertSame(
            1,
            $social->authenticateByUserId(1, fromSocial: true)->id,
            'the provider vouches for the address',
        );
        self::assertSame(1, $this->makeService($this->makeUser(), $confirm)->authenticateByUserId(1)->id);
        self::assertSame(1, $this->makeService($this->makeUser(verified: false))->authenticateByUserId(1)->id);
    }

    public function test_a_login_by_id_spends_the_login_budget(): void
    {
        self::$throttled = [];

        $this->makeService($this->makeUser())->authenticateByUserId(1);

        self::assertSame(['login'], self::$throttled);
    }

    public function test_a_site_without_the_two_factor_switch_does_not_ask_for_it(): void
    {
        $service = $this->makeService($this->makeUser(twoFactor: true), ['auth.two_factor.enabled' => null]);

        self::assertSame(1, $service->authenticateByUserId(1)->id);
    }

    public function test_a_first_login_that_cannot_be_written_is_not_first_and_is_logged(): void
    {
        $GLOBALS['__auth_services_log'] = [];

        // No database here: the insert fails the way a broken connection does.
        self::assertFalse(FirstLogin::mark($this->makeUser()));

        self::assertCount(1, $GLOBALS['__auth_services_log']);
        [$message, $context] = $GLOBALS['__auth_services_log'][0];
        self::assertSame('auth.first_login.unmarked', $message);
        self::assertSame(1, $context['user_id']);
        self::assertIsString($context['error']);
        unset($GLOBALS['__auth_services_log']);
    }

    private function makeUser(bool $twoFactor = false, bool $temporary = false, bool $verified = true): User
    {
        $user = new User();
        $user->id = 1;
        $user->name = 'tester';
        $user->verified = $verified;
        $user->isTemporary = $temporary;

        if ($twoFactor) {
            $user->two_factor_secret = 'SECRET';
            $user->two_factor_confirmed_at = new \DateTimeImmutable();
        }

        return $user;
    }

    /** @param array<string, mixed> $config overrides; null drops the key */
    private function makeService(User $user, array $config = []): AuthenticationService
    {
        $repository = $this->createMock(UserRepository::class);
        $repository->method('findByPK')->willReturn($user);

        $service = new class() extends AuthenticationService {
            public ?User $loggedIn = null;

            public ?UserRepository $repositoryStub = null;

            public function __construct()
            {
                // Bypass the real graph: these tests exercise the guard order only.
            }

            protected function getUserRepository(): UserRepository
            {
                return $this->repositoryStub;
            }

            protected function throttle(
                string $action = 'default',
                int $limit = 5,
                int $decay = 60,
                int $burst = 5,
                ?string $subject = null,
            ): void {
                IdentityLoginGuardsTest::$throttled[] = $action;
            }

            protected function setCurrentUser(User $user): void
            {
                $this->loggedIn = $user;
            }
        };

        $service->repositoryStub = $repository;

        $values = $config + ['auth.two_factor.enabled' => true, 'auth.registration.confirm_email' => false];
        $config = $this->createStub(ConfigurationService::class);
        $config
            ->method('get')
            ->willReturnCallback(static fn(string $key, mixed $default = null): mixed => $values[$key] ?? $default);

        $property = new ReflectionProperty(AuthenticationService::class, 'config');
        $property->setAccessible(true);
        $property->setValue($service, $config);

        return $service;
    }
}

namespace Flute\Core\Modules\Auth\Services;

if (!function_exists(__NAMESPACE__ . '\events')) {
    /** Namespace-local stub: the guard tests run without the application container. */
    function events(): object
    {
        return new class() {
            public function dispatch(object $event, string $name): void
            {
            }
        };
    }
}

if (!function_exists(__NAMESPACE__ . '\app')) {
    /** Namespace-local stub: a social sign-in asks the container for the elevation service. */
    function app(): object
    {
        return new class() {
            public function __call(string $name, array $arguments): void
            {
            }
        };
    }
}

if (!function_exists(__NAMESPACE__ . '\logs')) {
    /** Namespace-local stub: warnings land in $GLOBALS['__auth_services_log']. */
    function logs(): object
    {
        return new class() {
            public function warning(string $message, array $context = []): void
            {
                $GLOBALS['__auth_services_log'][] = [$message, $context];
            }
        };
    }
}
