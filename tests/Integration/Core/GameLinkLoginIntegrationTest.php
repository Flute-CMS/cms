<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\GameLink\LinkAccounts;
use Flute\Core\Api\GameLink\LinkClaims;
use Flute\Core\Api\GameLink\LinkGuard;
use Flute\Core\Api\GameLink\LinkIdentity;
use Flute\Core\Api\Http\Controllers\GameLinkAccountController;
use Flute\Core\Api\Http\Controllers\GameLinkController;
use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Services\CsrfTokenService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class GameLinkLoginIntegrationTest extends IntegrationTestCase
{
    private const OFFLINE_UUID = 'b50ad385-829d-3141-a216-7e7d7539ba7f';

    /** @var list<User> */
    private array $users = [];

    /** @var list<Server> */
    private array $servers = [];

    /** @var list<IdentityRef> */
    private array $identities = [];

    /** @var list<object> */
    private array $created = [];

    private ?Session $session = null;

    public function test_a_sign_in_link_is_only_for_an_account_that_linked_the_player_itself(): void
    {
        $this->boot();
        $accounts = app(LinkAccounts::class);
        $user = $this->user();
        $server = $this->server();
        $identity = $this->identity();

        try {
            $player = app(PlayerService::class)->findOrCreate($identity, 'Notch');
            self::assertNotNull($player);
            app(PlayerService::class)->attach($player, new IdentityRef('user', (string) $user->id));
            self::assertSame($user->id, $accounts->userFor($identity)?->id);

            $this->assertApiError('login_disabled', static fn() => $accounts->loginUrl($identity, $server));

            $server->setSettings([LinkAccounts::SETTING_ALLOW_LOGIN => true]);
            $server->saveOrFail();
            $this->assertApiError('not_linked', static fn() => $accounts->loginUrl($identity, $server));

            app(LinkClaims::class)->claim($identity, 'Notch', $accounts->issueCode($user)->code, $server);
            $login = $accounts->loginUrl($identity, $server);
            self::assertStringContainsString('/link/login/', $login['url']);
            self::assertCount(1, db()
                ->select()
                ->from('audit_logs')
                ->where(['action' => 'gamelink.login_issued', 'entity_id' => (string) $user->id]));

            $this->grant($user, 'admin.users');
            $this->assertApiError('login_disabled', static fn() => $accounts->loginUrl($identity, $server));
        } finally {
            $this->cleanup();
        }
    }

    public function test_the_link_signs_in_once_and_only_from_the_browser_that_opened_it(): void
    {
        $app = $this->boot();
        $accounts = app(LinkAccounts::class);
        $user = $this->user();
        $server = $this->server([LinkAccounts::SETTING_ALLOW_LOGIN => true]);
        $identity = $this->identity();

        try {
            app(LinkClaims::class)->claim($identity, 'Notch', $accounts->issueCode($user)->code, $server);
            app(LinkClaims::class)->confirm(
                $user,
                (int) db()->select('id')->from('link_codes')->where('user_id', $user->id)->run()->fetchColumn(),
            );
            $token = basename((string) parse_url($accounts->loginUrl($identity, $server)['url'], PHP_URL_PATH));
            $path = '/link/login/' . $token;

            $this->dispatch($app, $path, 'POST');
            self::assertNull(user()->getCurrentUser());
            self::assertNotNull($accounts->pendingLogin($token), 'a POST without the confirm page burns nothing');

            $page = $this->dispatch($app, $path, 'GET');
            self::assertSame(200, $page->getStatusCode());
            self::assertStringContainsString($user->name, (string) $page->getContent());
            self::assertNotNull($accounts->pendingLogin($token), 'opening the page burns nothing');

            $this->dispatch($app, $path, 'POST');
            self::assertSame($user->id, session()->get('user_id'));
            self::assertTrue(session()->get(GameLinkAccountController::SESSION_FROM_GAME));
            self::assertNull($accounts->pendingLogin($token));

            $this->dispatch($app, $path, 'POST');
            self::assertCount(1, db()
                ->select()
                ->from('audit_logs')
                ->where(['action' => 'gamelink.login', 'entity_id' => (string) $user->id]));
            self::assertContains(
                'csrf',
                (array) $app
                    ->get(RouterInterface::class)
                    ->getRoutes()
                    ->get('gamelink.login.confirm')
                    ?->getDefault('_middleware'),
            );
        } finally {
            user()->clearCurrentUser();
            $this->cleanup();
        }
    }

    public function test_the_card_of_an_unverified_player_shows_no_account(): void
    {
        $this->boot();
        $user = $this->user();
        $server = $this->server([LinkIdentity::SETTING_AUTH_MODE => LinkIdentity::MODE_OFFLINE]);
        $identity = new IdentityRef('minecraft_offline', self::OFFLINE_UUID);
        $this->identities[] = $identity;

        try {
            app(LinkAccounts::class)->link($user, $identity, 'Notch');
            $request = FluteRequest::create('/api/v1/link/players/minecraft_offline:' . self::OFFLINE_UUID);
            $request->attributes->set(LinkGuard::ATTRIBUTE, $server);

            $card = json_decode(
                (string) (new GameLinkController())
                    ->player($request, 'minecraft_offline:' . self::OFFLINE_UUID)
                    ->getContent(),
                true,
            )['data'];

            self::assertTrue($card['linked']);
            self::assertNull($card['user_id']);
            self::assertArrayNotHasKey('balance', $card);
            self::assertArrayNotHasKey('roles', $card);
        } finally {
            $this->cleanup();
        }
    }

    private function dispatch(App $app, string $path, string $method): Response
    {
        $request = FluteRequest::create($path, $method);
        $request->setSession($this->session ??= new Session(new MockArraySessionStorage()));
        $app->bind(FluteRequest::class, $request);
        $stack = $app->get(RequestStack::class);
        $stack->push($request);

        try {
            if ($method === 'POST') {
                $request->request->set('_csrf_token', $app->get(CsrfTokenService::class)->getToken());
            }

            return $app->get(RouterInterface::class)->dispatch($request);
        } finally {
            $stack->pop();
        }
    }

    private function boot(): App
    {
        $app = $this->bootApp('/link/login');
        $app->get(DatabaseConnection::class)->getOrm();
        $app->get(RouterInterface::class)->registerAttributeRoutesFromClass(GameLinkAccountController::class);

        return $app;
    }

    /** @param array<string, mixed> $settings */
    private function server(array $settings = []): Server
    {
        $server = new Server();
        $server->name = 'PHPUnit Link Login ' . bin2hex(random_bytes(3));
        $server->ip = '127.0.0.1';
        $server->port = 25565;
        $server->mod = 'minecraft';
        $server->setSettings($settings);
        $server->saveOrFail();

        return $this->servers[] = $server;
    }

    private function user(): User
    {
        $user = new User();
        $user->name = 'PHPUnit Login ' . bin2hex(random_bytes(3));
        $user->email = 'phpunit_login_' . bin2hex(random_bytes(6)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->saveOrFail();

        return $this->users[] = $user;
    }

    private function identity(): IdentityRef
    {
        return $this->identities[] = new IdentityRef(
            'minecraft',
            'aaaaaaaa-0000-4000-8000-' . bin2hex(random_bytes(6)),
        );
    }

    private function grant(User $user, string $name): void
    {
        $permission = Permission::query()->where(['name' => $name])->fetchOne();
        if (!$permission instanceof Permission) {
            $permission = new Permission();
            $permission->name = $name;
            $permission->desc = $name;
            $permission->saveOrFail();
            $this->created[] = $permission;
        }
        $role = new Role();
        $role->name = 'phpunit_login_' . bin2hex(random_bytes(3));
        $role->priority = 5;
        $role->addPermission($permission);
        $role->saveOrFail();
        $this->created[] = $role;
        $user->addRole($role);
        $user->saveOrFail();
    }

    private function assertApiError(string $code, callable $fn): void
    {
        try {
            $fn();
            self::fail('Expected ApiException ' . $code);
        } catch (ApiException $e) {
            self::assertSame($code, $e->errorCode);
        }
    }

    private function cleanup(): void
    {
        $db = db();
        foreach ($this->identities as $identity) {
            $row = $db
                ->select('player_id')
                ->from('player_identities')
                ->where('external_ref', $identity->value)
                ->run()
                ->fetch();
            if (is_array($row)) {
                $db->delete('player_identities', ['player_id' => $row['player_id']])->run();
                $db->delete('players', ['id' => $row['player_id']])->run();
            }
        }
        foreach ($this->servers as $server) {
            $db->delete('servers', ['id' => $server->id])->run();
        }
        foreach ($this->users as $user) {
            $db->delete('link_codes', ['user_id' => $user->id])->run();
            $db->delete('audit_logs', ['entity' => 'user', 'entity_id' => (string) $user->id])->run();
            $db->delete('audit_logs', ['actor_id' => $user->id])->run();
            $db->delete('user_roles', ['user_id' => $user->id])->run();
            $db->delete('users', ['id' => $user->id])->run();
        }
        foreach (array_reverse($this->created) as $row) {
            $row->delete();
        }
    }
}
