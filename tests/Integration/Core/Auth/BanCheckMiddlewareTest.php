<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use Flute\Core\Api\Auth\PersonalAccessTokenService;
use Flute\Core\Api\Http\Controllers\AuthApiController;
use Flute\Core\Api\Http\Controllers\ResourceApiController;
use Flute\Core\Api\Http\Controllers\TokenApiController;
use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\ApiKey;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserBlock;
use Flute\Core\Database\Entities\UserDevice;
use Flute\Core\Events\UserBlockChangedEvent;
use Flute\Core\Kernel\BlockedAddresses;
use Flute\Core\Modules\Auth\Wire\LoginWireSurface;
use Flute\Core\Modules\Auth\Wire\PasswordResetSurface;
use Flute\Core\Modules\Auth\Wire\RegisterSurface;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Router\Middlewares\BanCheckMiddleware;
use Flute\Core\Services\ConfigurationService;
use Flute\Core\Services\CsrfTokenService;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Wire\WireRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpKernel\Exception\HttpException;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class BanCheckMiddlewareTest extends IntegrationTestCase
{
    private const PASSWORD = 'BanCheck123!';

    /** @var list<Role|User|UserBlock|UserDevice> */
    private array $made = [];

    private App $app;

    public function test_an_address_of_a_banned_account_is_refused_and_an_expired_ban_lets_it_in(): void
    {
        $request = $this->boot();

        try {
            $banned = $this->userWithDevice($active = $this->freshIp());
            $this->block($banned, null);
            $lifted = $this->userWithDevice($expired = $this->freshIp());
            $this->block($lifted, new \DateTimeImmutable('-1 minute'));
            $this->userWithDevice($clean = $this->freshIp());
            $this->forgetLoaded();

            self::assertSame(Response::HTTP_FORBIDDEN, $this->statusFrom($request, $active));
            self::assertSame(Response::HTTP_OK, $this->statusFrom($request, $expired));
            self::assertSame(Response::HTTP_OK, $this->statusFrom($request, $clean));
        } finally {
            $this->cleanUp();
        }
    }

    public function test_a_signed_in_banned_account_is_refused_from_any_address(): void
    {
        $request = $this->boot();
        $request->cookies->set('remember_token', 'present');

        try {
            $banned = $this->user();
            $this->block($banned, new \DateTimeImmutable('+1 day'));
            $free = $this->user();

            user()->setCurrentUser($this->reloaded($banned), announce: false);
            self::assertSame(Response::HTTP_FORBIDDEN, $this->statusFrom($request, $this->freshIp()));

            user()->setCurrentUser($this->reloaded($free), announce: false);
            self::assertSame(Response::HTTP_OK, $this->statusFrom($request, $this->freshIp()));
        } finally {
            user()->clearCurrentUser();
            $this->cleanUp();
        }
    }

    public function test_on_a_shared_address_a_guest_only_signs_in_and_each_account_answers_for_its_own_block(): void
    {
        $request = $this->boot();
        $ip = $this->freshIp();
        $older = $this->userWithDevice($ip);
        $banned = $this->userWithDevice($ip);

        try {
            $this->block($banned, new \DateTimeImmutable('+1 day'));
            UserBlockChangedEvent::announce($banned, true);
            $this->forgetLoaded();

            $home = $this->send('GET', '/', $ip);
            self::assertSame(Response::HTTP_FORBIDDEN, $home->getStatusCode(), 'a guest on the address');
            self::assertStringContainsString('phpunit-ban', (string) $home->getContent());
            self::assertSame(Response::HTTP_FORBIDDEN, $this->send('GET', '/register', $ip)->getStatusCode());
            self::assertSame(Response::HTTP_FORBIDDEN, $this->wire($ip, RegisterSurface::ID, 'register', [
                'name' => 'Nobody',
                'login' => 'nobody' . bin2hex(random_bytes(3)),
                'email' => 'phpunit_ban_new_' . bin2hex(random_bytes(4)) . '@example.test',
                'password' => self::PASSWORD,
                'password_confirmation' => self::PASSWORD,
            ])->getStatusCode(), 'registration');
            self::assertSame(Response::HTTP_OK, $this->send('GET', '/login', $ip)->getStatusCode(), 'the login page');
            // API routes are registered on the web only.
            $this->app->get(RouterInterface::class)->registerAttributeRoutesFromClass(AuthApiController::class);
            self::assertSame(
                Response::HTTP_FORBIDDEN,
                $this->send('POST', '/api/v1/auth/register', $ip)->getStatusCode(),
                'API registration',
            );
            app(ConfigurationService::class)->set('auth.only_modal', true);
            $loginModal = 'hx-get="' . parse_url((string) url(route('login')), PHP_URL_PATH) . '"';
            self::assertStringContainsString($loginModal, (string) $this->send('GET', '/', $ip)->getContent());
            self::assertSame(
                Response::HTTP_OK,
                $this->send('GET', '/login', $ip, htmx: true)->getStatusCode(),
                'the modal',
            );
            self::assertSame(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                $this->send('POST', '/api/translate', $ip, ['translations' => []])->getStatusCode(),
            );
            app(ConfigurationService::class)->set('auth.only_modal', false);
            $reset = $this->wire($ip, PasswordResetSurface::ID, 'reset', ['loginOrEmail' => $older->login]);
            self::assertSame(Response::HTTP_OK, $reset->getStatusCode(), 'the password reset');

            $this->signIn($ip, $older);
            self::assertSame(Response::HTTP_OK, $this->send('GET', '/', $ip, signedIn: true)->getStatusCode(), 'older');
            auth()->logout();

            $this->signIn($ip, $banned);
            $own = $this->send('GET', '/', $ip, signedIn: true);
            self::assertSame(Response::HTTP_FORBIDDEN, $own->getStatusCode(), 'the banned account signed in');
            self::assertStringContainsString('phpunit-ban', (string) $own->getContent());
            self::assertSame(
                Response::HTTP_FORBIDDEN,
                $this->send('GET', '/', $this->freshIp(), signedIn: true)->getStatusCode(),
            );
            self::assertSame(
                Response::HTTP_FOUND,
                $this->send('POST', '/logout', $ip, signedIn: true)->getStatusCode(),
            );
            self::assertFalse(user()->isLoggedIn(), 'a blocked account signs out');
        } finally {
            $this->forget([$older, $banned]);
        }
    }

    public function test_an_address_opens_again_when_the_ban_is_lifted_or_runs_out(): void
    {
        $request = $this->boot();
        $ip = $this->freshIp();
        $older = $this->userWithDevice($ip);
        $banned = $this->userWithDevice($ip);

        try {
            $block = $this->block($banned, new \DateTimeImmutable('+1 day'));
            UserBlockChangedEvent::announce($banned, true);
            $this->forgetLoaded();
            self::assertSame(Response::HTTP_FORBIDDEN, $this->statusFrom($request, $ip), 'banned');

            $banned = $this->reloaded($banned);
            auth()->revokeSignIns($banned);
            BanCheckMiddleware::forgetAddresses($banned);
            self::assertSame(Response::HTTP_FORBIDDEN, $this->statusFrom($request, $ip), 'sessions ended again');

            db()->update('user_blocks', ['is_active' => 0], ['id' => $block->id])->run();
            UserBlockChangedEvent::announce($banned, false);
            self::assertSame(Response::HTTP_OK, $this->statusFrom($request, $ip), 'unbanned');

            $again = $this->block($banned, new \DateTimeImmutable('+1 day'));
            UserBlockChangedEvent::announce($banned, true);
            self::assertSame(Response::HTTP_FORBIDDEN, $this->statusFrom($request, $ip), 'banned again');

            // Not announced: the cached verdict itself ends with the block.
            db()->update(
                'user_blocks',
                ['blocked_until' => new \DateTimeImmutable('+2 seconds')],
                ['id' => $again->id],
            )->run();
            BanCheckMiddleware::forgetAddresses($banned);
            $this->forgetLoaded();
            self::assertSame(Response::HTTP_FORBIDDEN, $this->statusFrom($request, $ip), 'cached until it runs out');
            sleep(3);
            self::assertSame(Response::HTTP_OK, $this->statusFrom($request, $ip), 'ran out');
        } finally {
            $this->forget([$older, $banned]);
        }
    }

    public function test_a_page_stored_before_the_boot_is_kept_from_a_banned_address(): void
    {
        $this->boot();
        $banned = $this->userWithDevice($ip = $this->freshIp());

        try {
            BlockedAddresses::forget();
            self::assertFalse(BlockedAddresses::admits($ip), 'no list, no stored page');

            BlockedAddresses::refresh();
            self::assertTrue(BlockedAddresses::admits($ip));

            $this->block($banned, null);
            UserBlockChangedEvent::announce($banned, true);
            self::assertFalse(BlockedAddresses::admits($ip), 'the list is dropped with the block');

            BlockedAddresses::refresh();
            self::assertFalse(BlockedAddresses::admits($ip));
            self::assertTrue(BlockedAddresses::admits($this->freshIp()));
        } finally {
            BlockedAddresses::forget();
            $this->forget([$banned]);
        }
    }

    public function test_administrators_signed_out_on_a_banned_address_sign_in(): void
    {
        $this->boot();
        $ip = $this->freshIp();
        $boss = $this->userWithDevice($ip, 'admin.boss');
        $admin = $this->userWithDevice($ip, 'admin');
        $banned = $this->userWithDevice($ip);

        try {
            $this->block($banned, null);
            UserBlockChangedEvent::announce($banned, true);
            $this->forgetLoaded();
            self::assertSame(Response::HTTP_FORBIDDEN, $this->send('GET', '/', $ip)->getStatusCode());

            foreach ([$boss, $admin] as $account) {
                $this->signIn($ip, $account);
                self::assertSame(Response::HTTP_OK, $this->send('GET', '/', $ip, signedIn: true)->getStatusCode());
                auth()->logout();
            }
        } finally {
            $this->forget([$boss, $admin, $banned]);
        }
    }

    public function test_on_a_banned_address_an_api_token_answers_for_its_own_account(): void
    {
        $this->boot();
        foreach ([AuthApiController::class, TokenApiController::class, ResourceApiController::class] as $controller) {
            $this->app->get(RouterInterface::class)->registerAttributeRoutesFromClass($controller);
        }
        $ip = $this->freshIp();
        $banned = $this->userWithDevice($ip);
        $free = $this->user('admin.roles');
        $keys = [];

        try {
            $this->block($banned, new \DateTimeImmutable('+1 day'));
            UserBlockChangedEvent::announce($banned, true);
            $this->forgetLoaded();
            $tokens = app(PersonalAccessTokenService::class);
            $key = static function (User $owner) use (&$keys): string {
                $plain = 'phpunit-ban-key-' . bin2hex(random_bytes(12));
                $key = new ApiKey();
                $key->key = ApiKey::hashPlainKey($plain);
                $key->name = 'phpunit_ban_key_' . bin2hex(random_bytes(4));
                $key->scopes = ['roles:read'];
                $key->ownerId = $owner->id;
                $key->addPermission(Permission::findOne(['name' => 'admin.roles']));
                $key->saveOrFail();
                $keys[] = $key->name;

                return $plain;
            };

            $own = $tokens->issue($this->reloaded($free), 'phpunit')->plainTextToken;
            $bannedOwn = $tokens->issue($this->reloaded($banned), 'phpunit')->plainTextToken;
            $bannedKey = $key($banned);
            self::assertSame(200, $this->send('GET', '/api/v1/auth/me', $ip, bearer: $own)->getStatusCode(), 'PAT');
            $owned = $key($free);
            self::assertSame(200, $this->send('GET', '/api/v1/roles', $ip, bearer: $owned)->getStatusCode(), 'key');

            self::assertSame(200, $this->send('GET', '/api/v1/auth', $ip)->getStatusCode(), 'how to sign in');
            self::assertSame(403, $this->send('POST', '/api/v1/auth/register', $ip)->getStatusCode(), 'registration');
            self::assertSame(
                403,
                $this->send('GET', '/', $ip, bearer: 'junk')->getStatusCode(),
                'a header is no token',
            );
            self::assertSame(401, $this->send('GET', '/api/v1/roles', $ip, bearer: 'junk')->getStatusCode());

            $clean = $this->freshIp();
            self::assertSame(403, $this->send('GET', '/api/v1/auth/me', $clean, bearer: $bannedOwn)->getStatusCode());
            self::assertSame(403, $this->send('GET', '/api/v1/roles', $clean, bearer: $bannedKey)->getStatusCode());
        } finally {
            db()->delete('api_keys', ['name' => [
                'IN' => new \Cycle\Database\Injection\Parameter($keys ?: ['']),
            ]])->run();
            db()->delete('personal_access_tokens', ['user_id' => ['IN' => new \Cycle\Database\Injection\Parameter([
                $free->id,
                $banned->id,
            ])]])->run();
            $this->forget([$banned, $free]);
        }
    }

    private function boot(): FluteRequest
    {
        $this->app = $this->bootApp();
        $this->app->get(DatabaseConnection::class)->getOrm();
        app(ConfigurationService::class)->set('installer.finished', true);
        app(ConfigurationService::class)->set('auth.only_modal', false);
        app(ConfigurationService::class)->set('auth.reset_password', true);
        app(ConfigurationService::class)->set('auth.captcha.enabled.login', false);
        // The web boot registers these; a test runs in the CLI.
        $this->app
            ->get(WireRegistry::class)
            ->lazy(LoginWireSurface::ID, LoginWireSurface::class)
            ->lazy(RegisterSurface::ID, RegisterSurface::class)
            ->lazy(PasswordResetSurface::ID, PasswordResetSurface::class);

        return $this->app->get(FluteRequest::class);
    }

    /** @param array<string, mixed> $input */
    private function send(
        string $method,
        string $uri,
        string $ip,
        array $input = [],
        bool $signedIn = false,
        bool $htmx = false,
        ?string $bearer = null,
    ): Response {
        $cookies = $signedIn ? [(string) ( config('app.session')['name'] ?? 'flute_session' ) => 'phpunit'] : [];
        $server = ['REMOTE_ADDR' => $ip] + ( $htmx ? ['HTTP_HX_REQUEST' => 'true'] : [] );
        if ($bearer !== null) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer ' . $bearer;
        }
        $request = FluteRequest::create($uri, $method, $input, $cookies, [], $server);
        $request->setSession($this->app->get(SessionInterface::class));
        $this->app->get(RequestStack::class)->push($request);
        if ($method !== 'GET') {
            $request->request->set('_csrf_token', $this->app->get(CsrfTokenService::class)->getToken());
        }
        $this->app->bind(FluteRequest::class, $request);
        $this->forgetLoaded();

        return $this->app->get(RouterInterface::class)->dispatch($request);
    }

    /** @param array<string, mixed> $input */
    private function wire(string $ip, string $surface, string $action, array $input): Response
    {
        return $this->send('POST', '/wire?_surface=' . $surface . '&_action=' . $action, $ip, $input, htmx: true);
    }

    private function signIn(string $ip, User $user): void
    {
        $answer = $this->wire($ip, LoginWireSurface::ID, 'login', [
            'loginOrEmail' => $user->login,
            'password' => self::PASSWORD,
        ]);

        self::assertSame(Response::HTTP_OK, $answer->getStatusCode(), (string) $answer->getContent());
        self::assertTrue(user()->isLoggedIn(), 'signed in as ' . $user->login);
        self::assertSame($user->id, user()->id);
    }

    /** @param list<User> $users */
    private function forget(array $users): void
    {
        user()->clearCurrentUser();
        foreach ($users as $user) {
            foreach (['user_devices', 'user_blocks', 'user_roles', 'remember_tokens'] as $table) {
                db()->delete($table, ['user_id' => $user->id])->run();
            }
        }
        $this->cleanUp();
        foreach ($users as $user) {
            db()->delete('users', ['id' => $user->id])->run();
        }
    }

    private function statusFrom(FluteRequest $request, string $ip): int
    {
        $request->server->set('REMOTE_ADDR', $ip);

        try {
            return (new BanCheckMiddleware())
                ->handle($request, static fn(): Response => new Response('passed'))
                ->getStatusCode();
        } catch (HttpException $refused) {
            return $refused->getStatusCode();
        }
    }

    private function freshIp(): string
    {
        return '10.' . random_int(0, 255) . '.' . random_int(0, 255) . '.' . random_int(1, 254);
    }

    private function user(?string $permission = null): User
    {
        $user = new User();
        $user->name = 'PHPUnit Ban';
        $user->login = 'ban' . bin2hex(random_bytes(5));
        $user->email = 'phpunit_ban_' . bin2hex(random_bytes(5)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->setPassword(self::PASSWORD);
        $user->saveOrFail();
        array_unshift($this->made, $user);

        if ($permission !== null) {
            $role = new Role();
            $role->name = 'phpunit_ban_' . bin2hex(random_bytes(3));
            $role->priority = 5;
            $role->saveOrFail();
            $role->addPermission(Permission::query()->where(['name' => $permission])->fetchOne());
            $role->saveOrFail();
            $user->addRole($role);
            $user->saveOrFail();
            $this->made[] = $role;
        }

        return $user;
    }

    private function userWithDevice(string $ip, ?string $permission = null): User
    {
        $user = $this->user($permission);
        $device = new UserDevice();
        $device->user = $user;
        $device->deviceDetails = 'PHPUnit';
        $device->ip = $ip;
        $device->saveOrFail();
        array_unshift($this->made, $device);

        return $user;
    }

    private function block(User $user, ?\DateTimeImmutable $until): UserBlock
    {
        $block = new UserBlock();
        $block->user = $user;
        $block->blockedBy = $user;
        $block->reason = 'phpunit-ban';
        $block->blockedUntil = $until;
        $block->saveOrFail();
        array_unshift($this->made, $block);

        return $block;
    }

    /** Each request starts with an empty identity map; the rows made above must be read from the database. */
    private function forgetLoaded(): void
    {
        app(DatabaseConnection::class)->getOrm()->getHeap()->clean();
    }

    private function reloaded(User $user): User
    {
        $this->forgetLoaded();

        return User::query()->where('id', $user->id)->load('blocksReceived')->fetchOne();
    }

    private function cleanUp(): void
    {
        foreach ($this->made as $row) {
            $row::findByPK($row->id)?->delete();
        }
    }
}
