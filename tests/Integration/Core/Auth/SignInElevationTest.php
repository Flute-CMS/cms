<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use Flute\Core\Auth\Middleware\ElevatedMiddleware;
use Flute\Core\Authorization\ElevationClass;
use Flute\Core\Authorization\ElevationService;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\RememberToken;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserDevice;
use Flute\Core\Exceptions\TwoFactorRequiredException;
use Flute\Core\Modules\Auth\Services\AuthenticationService;
use Flute\Core\Services\ConfigurationService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Response;

/**
 * The confirmed login opens at sign-in only when the sign-in itself proved the credential the dialog would ask for.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SignInElevationTest extends IntegrationTestCase
{
    private const PASSWORD = 'PHPUnit-Pass-2026';

    /** @var list<int> */
    private array $users = [];

    protected function tearDown(): void
    {
        foreach ($this->users as $id) {
            foreach (RememberToken::query()->where('user_id', $id)->fetchAll() as $token) {
                $token->delete();
            }
            foreach (UserDevice::query()->where('user_id', $id)->fetchAll() as $device) {
                $device->delete();
            }
            User::findByPK($id)?->delete();
        }

        parent::tearDown();
    }

    public function test_a_password_sign_in_opens_the_window(): void
    {
        $user = $this->boot();

        $this->signIn($user);

        self::assertSame($user->id, user()->getCurrentUser()?->id);
        self::assertSame(Response::HTTP_OK, $this->through()->getStatusCode());
        self::assertTrue(app(ElevationService::class)->passes());
    }

    public function test_a_session_restored_from_the_remember_cookie_is_asked(): void
    {
        $user = $this->boot();
        $token = 'phpunit_' . bin2hex(random_bytes(16));
        $device = new UserDevice();
        $device->user = $user;
        $device->deviceDetails = 'PHPUnit Chrome';
        $device->ip = '10.0.0.2';
        $device->saveOrFail();
        $remembered = new RememberToken();
        $remembered->user = $user;
        $remembered->userDevice = $device;
        $remembered->token = hash('sha256', $token);
        $remembered->lastUsedAt = new \DateTimeImmutable();
        $remembered->saveOrFail();
        orm()->getHeap()->clean();

        // Whatever a browser that kept its session cookie still carries is not this restore's either.
        session()->set(ElevationService::PROVED_KEY, time());
        $service = user();
        ( new \ReflectionProperty($service, 'userToken') )->setValue($service, $token);
        $service->authSession(true);

        self::assertSame($user->id, $service->getCurrentUser()?->id, 'the cookie signs the person in');
        self::assertFalse(app(ElevationService::class)->isElevated());
        self::assertFalse(app(ElevationService::class)->isElevated(ElevationClass::Moderation));
        $refused = $this->through();
        self::assertSame(Response::HTTP_FORBIDDEN, $refused->getStatusCode());
        self::assertSame('password', $refused->headers->get('X-Elevation-Required'));
        self::assertSame(Response::HTTP_FORBIDDEN, $this->through('moderation')->getStatusCode());
    }

    public function test_with_a_second_factor_the_window_opens_only_after_the_code(): void
    {
        $user = $this->boot(twoFactor: true);

        try {
            $this->signIn($user);
            self::fail('the password alone must not sign a two-factor account in');
        } catch (TwoFactorRequiredException) {
            self::assertNull(user()->getCurrentUser());
            self::assertNull(session()->get(ElevationService::PROVED_KEY), 'the password is only the first factor');
        }

        $signedIn = auth()->authenticateById($user->id, false, false, true);

        self::assertSame($user->id, $signedIn->id);
        self::assertSame(Response::HTTP_OK, $this->through()->getStatusCode());
    }

    public function test_a_sign_in_that_verified_no_credential_is_asked(): void
    {
        $user = $this->boot();

        // A mailed link, a game-server login.
        auth()->authenticateById($user->id);

        self::assertSame($user->id, user()->getCurrentUser()?->id);
        self::assertSame(Response::HTTP_FORBIDDEN, $this->through()->getStatusCode());
        self::assertSame(Response::HTTP_FORBIDDEN, $this->through('moderation')->getStatusCode());
    }

    public function test_the_window_does_not_follow_the_session_to_another_account(): void
    {
        $user = $this->boot();
        $other = $this->user();
        $this->signIn($user);
        self::assertTrue(app(ElevationService::class)->isElevated());

        auth()->authenticateById($other->id);

        self::assertSame($other->id, user()->getCurrentUser()?->id);
        self::assertFalse(app(ElevationService::class)->isElevated());
        self::assertFalse(app(ElevationService::class)->isElevated(ElevationClass::Moderation));
    }

    public function test_issuing_the_session_to_an_account_drops_what_the_session_confirmed_before(): void
    {
        $user = $this->boot();
        $other = $this->user();
        $this->signIn($user);
        app(ElevationService::class)->passes();

        // The sign-in core itself, without the sign-out that precedes it on every route.
        app(AuthenticationService::class)->authenticateByUserId($other->id);

        self::assertSame($other->id, user()->getCurrentUser()?->id);
        self::assertNull(session()->get(ElevationService::PROVED_KEY));
        self::assertNull(session()->get(ElevationService::USED_KEY));
    }

    public function test_a_registration_with_a_password_opens_the_window(): void
    {
        $this->boot();
        $login = 'phpunit' . bin2hex(random_bytes(4));

        $user = auth()->register([
            'login' => $login,
            'name' => 'PHPUnit Registered',
            'email' => $login . '@example.test',
            'password' => self::PASSWORD,
            'remember_me' => false,
        ]);
        $this->users[] = (int) $user->id;

        self::assertSame($user->id, user()->getCurrentUser()?->id);
        self::assertTrue(app(ElevationService::class)->passes());
    }

    public function test_the_route_gate_asks_moderation_of_ones_own_account_as_strict(): void
    {
        $user = $this->boot();
        $other = $this->user();
        $this->signIn($user);
        session()->set(ElevationService::PROVED_KEY, time() - 3600);

        self::assertSame(Response::HTTP_FORBIDDEN, $this->through()->getStatusCode(), 'strict, an hour later');
        self::assertSame(Response::HTTP_OK, $this->through('moderation', $other->id)->getStatusCode());
        self::assertSame(Response::HTTP_FORBIDDEN, $this->through('moderation', $user->id)->getStatusCode());
        self::assertSame(Response::HTTP_FORBIDDEN, $this->through('strict', $other->id)->getStatusCode());
        self::assertNull(session()->get(ElevationService::USED_KEY), 'nothing above restarted the idle time');

        app(ConfigurationService::class)->set('auth.elevation_moderation_ttl', 0);
        self::assertSame(Response::HTTP_FORBIDDEN, $this->through('moderation', $other->id)->getStatusCode());

        app(ConfigurationService::class)->set('auth.step_up_enabled', false);
        self::assertSame(Response::HTTP_OK, $this->through()->getStatusCode(), 'the setting "never"');
    }

    private function signIn(User $user): void
    {
        auth()->authenticate(['login' => $user->login, 'password' => self::PASSWORD, 'remember_me' => false]);
    }

    /** One request through the `elevated` route gate, as `elevated[:class,id]` on a route with `{id}`. */
    private function through(?string $class = null, ?int $account = null): Response
    {
        $request = FluteRequest::create('/profile/' . ( $account ?? 0 ) . '/act', 'POST', server: [
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]);
        $request->attributes->set('id', (string) $account);
        $next = static fn(): Response => new Response('ran');
        $gate = app(ElevatedMiddleware::class);

        return $class === null ? $gate->handle($request, $next) : $gate->handle($request, $next, $class, 'id');
    }

    private function boot(bool $twoFactor = false): User
    {
        // The sign-in throttle counts per address and outlives the process: every test signs in from its own.
        $_SERVER['REMOTE_ADDR'] = '10.' . random_int(0, 255) . '.' . random_int(0, 255) . '.' . random_int(1, 254);
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $config = app(ConfigurationService::class);
        foreach ([
            'auth.step_up_enabled' => true,
            'auth.elevation_ttl' => 900,
            'auth.elevation_max' => 14400,
            'auth.elevation_moderation_ttl' => 43200,
            'auth.two_factor.enabled' => true,
            'auth.registration.confirm_email' => false,
            'auth.remember_me' => true,
            'auth.security_token' => false,
            'auth.check_ip' => false,
            'legal.consent.required' => false,
        ] as $key => $value) {
            $config->set($key, $value);
        }

        return $this->user($twoFactor);
    }

    private function user(bool $twoFactor = false): User
    {
        $login = 'phpunit' . bin2hex(random_bytes(4));
        $user = new User();
        $user->name = 'PHPUnit Sign-in';
        $user->login = $login;
        $user->email = $login . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->setPassword(self::PASSWORD);
        if ($twoFactor) {
            $user->two_factor_secret = 'JBSWY3DPEHPK3PXP';
            $user->two_factor_confirmed_at = new \DateTimeImmutable();
        }
        $user->saveOrFail();
        $this->users[] = (int) $user->id;

        return $user;
    }
}
