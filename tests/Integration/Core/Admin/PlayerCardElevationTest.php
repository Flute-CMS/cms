<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\Packages\Players\Pages\PlayerCardPage;
use Flute\Admin\Packages\Players\Surfaces\PlayerBanSurface;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Routing\ActionController;
use Flute\Admin\UI\Routing\SurfaceActionController;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;
use Flute\Core\Authorization\ElevationService;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserBlock;
use Flute\Core\Database\Entities\UserDevice;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Services\ConfigurationService;
use Flute\Core\Services\CsrfTokenService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

/**
 * Moderation of another account from the admin player card passes on a sign-in of the same day, like the same
 * actions on the profile card; on one's own account, and for whatever cannot be taken back, the password is recent.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PlayerCardElevationTest extends IntegrationTestCase
{
    protected static function ownedTables(): array
    {
        return [
            'roles',
            'role_permissions',
            'users',
            'user_roles',
            'user_devices',
            'remember_tokens',
            'user_blocks',
            'audit_logs',
            'user_action_logs',
        ];
    }

    public function test_moderation_runs_on_a_sign_in_too_old_for_a_strict_action(): void
    {
        $this->bootApp('/admin/players')->get(DatabaseConnection::class)->getOrm();
        app(ConfigurationService::class)->set('auth.step_up_enabled', true);
        template()->addNamespace('admin', path('app/Core/Modules/Admin/Resources/views'));
        app(AdminSurfaceRegistry::class)->register(new PlayerBanSurface());

        $player = new User();
        $player->name = 'PHPUnit Card Player';
        $player->email = 'phpunit_card_player_' . bin2hex(random_bytes(6)) . '@example.test';
        $player->verified = false;
        $player->approved = true;
        $player->save();

        [$device, $other] = [$this->device($player), $this->device($player)];
        orm()->getHeap()->clean();
        $admin = $this->signInAsBoss();
        $config = app(ConfigurationService::class);

        // A ban ends the sessions itself, so the session actions go first.
        $steps = [
            'terminateSession' => fn(): bool => !$this->deviceExists($device->id),
            'clearUserSessions' => fn(): bool => !$this->deviceExists($other->id),
            'ban' => static fn(): bool => UserBlock::inForce()->where('user_id', $player->id)->count() > 0,
            'unblockUser' => static fn(): bool => UserBlock::inForce()->where('user_id', $player->id)->count() === 0,
            'verifyUserEmail' => static fn(): bool => (bool) db()
                ->select('verified')
                ->from('users')
                ->where('id', $player->id)
                ->run()
                ->fetchColumn(),
        ];

        foreach ($steps as $action => $done) {
            $this->provedAgo(null);
            $this->assertAsked($this->send($action, $player->id, $device->id), $action . ' with nothing proven');

            $this->provedAgo(13 * 3600);
            $this->assertAsked($this->send($action, $player->id, $device->id), $action . ' past the moderation time');

            $this->provedAgo(3600);
            $config->set('auth.elevation_moderation_ttl', 0);
            $this->assertAsked($this->send($action, $player->id, $device->id), $action . ' asked like a strict one');
            $config->set('auth.elevation_moderation_ttl', 43200);

            $ran = $this->send($action, $player->id, $device->id);
            self::assertSame(Response::HTTP_OK, $ran->getStatusCode(), $action);
            self::assertTrue($done(), $action . ' did not run');
            self::assertNull(session()->get(ElevationService::USED_KEY), $action . ' restarted the strict idle time');
        }

        // An hour after the password: moderation passed above, these do not.
        foreach (['resetUserTwoFactor', 'deleteUser'] as $strict) {
            $this->assertAsked($this->send($strict, $player->id, $device->id), $strict);
        }
        foreach (['clearUserSessions', 'verifyUserEmail'] as $own) {
            $this->assertAsked($this->send($own, $admin->id, $device->id), $own . ' on one\'s own account');
        }

        $this->provedAgo(60);
        $response = $this->send('resetUserTwoFactor', $player->id, $device->id);
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertIsInt(session()->get(ElevationService::USED_KEY), 'a strict pass restarts the idle time');
    }

    public function test_the_profile_card_routes_ask_the_same_way_through_the_router(): void
    {
        $app = $this->bootApp('/api/profile/1/toggle-verified', 'POST');
        $app->get(DatabaseConnection::class)->getOrm();
        app(ConfigurationService::class)->set('auth.step_up_enabled', true);

        $player = new User();
        $player->name = 'PHPUnit Profile Player';
        $player->email = 'phpunit_profile_player_' . bin2hex(random_bytes(6)) . '@example.test';
        $player->verified = false;
        $player->approved = true;
        $player->save();
        orm()->getHeap()->clean();
        $admin = $this->signInAsBoss();
        $verified = static fn(int $id): bool => (bool) db()
            ->select('verified')
            ->from('users')
            ->where('id', $id)
            ->run()
            ->fetchColumn();
        $post = static function (string $path) use ($app): Response {
            $request = FluteRequest::create('/api/profile/' . $path, 'POST', server: [
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
            ]);
            $request->setSession(session());
            $app->bind(FluteRequest::class, $request);
            $stack = $app->get(RequestStack::class);
            $stack->push($request);

            try {
                $request->request->set('_csrf_token', $app->get(CsrfTokenService::class)->getToken());

                return $app->get(RouterInterface::class)->dispatch($request);
            } finally {
                $stack->pop();
            }
        };

        $this->provedAgo(null);
        $this->assertAsked($post($player->id . '/toggle-verified'), 'nothing proven');
        self::assertFalse($verified($player->id));

        // An hour after the password: moderation of another account passes, money and one's own account do not.
        $this->provedAgo(3600);
        $ran = $post($player->id . '/toggle-verified');
        self::assertSame(Response::HTTP_OK, $ran->getStatusCode(), (string) $ran->getContent());
        self::assertTrue($verified($player->id));
        $this->assertAsked($post($admin->id . '/toggle-verified'), 'one\'s own account');
        self::assertTrue($verified($admin->id), 'the refused toggle changed nothing');
        $this->assertAsked($post($player->id . '/add-balance'), 'money');
        $this->assertAsked($post($player->id . '/remove-balance'), 'money');

        $this->provedAgo(13 * 3600);
        $this->assertAsked($post($player->id . '/toggle-verified'), 'past the moderation time');
        self::assertTrue($verified($player->id));
    }

    private function provedAgo(?int $seconds): void
    {
        session()->remove(ElevationService::USED_KEY);
        if ($seconds === null) {
            session()->remove(ElevationService::PROVED_KEY);
        } else {
            session()->set(ElevationService::PROVED_KEY, time() - $seconds);
        }
    }

    private function assertAsked(Response $response, string $what): void
    {
        self::assertSame(
            Response::HTTP_FORBIDDEN,
            $response->getStatusCode(),
            $what . ': ' . mb_substr((string) $response->getContent(), 0, 200),
        );
        self::assertSame('password', $response->headers->get('X-Elevation-Required'), $what);
    }

    private function send(string $action, int $userId, int $deviceId): Response
    {
        $input = ['_action' => $action, 'id' => $userId, 'deviceId' => $deviceId];
        app()->bind(FluteRequest::class, FluteRequest::create('/admin/players', 'POST', $input, server: [
            'HTTP_HX_REQUEST' => 'true',
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]));

        if ($action === 'ban') {
            $input += ['_surface' => PlayerBanSurface::ID, 'reason' => 'PHPUnit', 'duration' => '7'];

            return app(SurfaceActionController::class)->handle(PageContext::permissive($input));
        }

        return app(ActionController::class)->dispatch(new PlayerCardPage(), PageContext::permissive($input, [
            'user' => $userId,
        ]));
    }

    private function device(User $user): UserDevice
    {
        $device = new UserDevice();
        $device->user = $user;
        $device->deviceDetails = 'PHPUnit Chrome';
        $device->ip = '10.0.0.2';
        $device->saveOrFail();

        return $device;
    }

    private function deviceExists(int $id): bool
    {
        return (int) db()->select()->from('user_devices')->where('id', $id)->count() > 0;
    }

    private function signInAsBoss(): User
    {
        $permission = Permission::query()->where(['name' => 'admin.boss'])->fetchOne();
        self::assertInstanceOf(Permission::class, $permission);

        $role = new Role();
        $role->name = 'phpunit_card_boss_' . bin2hex(random_bytes(3));
        $role->priority = 5;
        $role->save();
        $role->addPermission($permission);
        $role->save();

        $admin = new User();
        $admin->name = 'PHPUnit Card Admin';
        $admin->email = 'phpunit_card_admin_' . bin2hex(random_bytes(6)) . '@example.test';
        $admin->verified = true;
        $admin->approved = true;
        $admin->setPassword('PHPUnit-Pass-2026');
        $admin->save();
        $admin->addRole($role);
        $admin->save();

        user()->clearCurrentUser();
        user()->setCurrentUser($admin);

        return $admin;
    }
}
