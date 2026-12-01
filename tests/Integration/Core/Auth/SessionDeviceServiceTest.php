<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use Flute\Admin\Packages\User\Handlers\TerminateUserSessionAction;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\RememberToken;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserDevice;
use Flute\Core\Modules\Auth\Services\AuthService;
use Flute\Core\Modules\Auth\Services\SessionDeviceService;
use Flute\Core\Services\UserService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Revocation is owner-scoped: other users' devices are never touched; the current device survives sign-out-everywhere-else.
 * A session whose device row was deleted is reported dead (UserService then expires it).
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SessionDeviceServiceTest extends IntegrationTestCase
{
    /** @var list<User> */
    private array $users = [];

    public function test_revoke_is_owner_scoped_and_kills_remember_tokens(): void
    {
        $this->boot();
        [$alice, $bob] = [$this->makeUser('alice'), $this->makeUser('bob')];

        $aliceSecond = $this->makeDevice($alice, 'Chrome/2');
        $this->makeToken($alice, $aliceSecond);
        $bobDevice = $this->makeDevice($bob, 'Firefox/1');

        try {
            $service = new SessionDeviceService();

            self::assertFalse($service->revoke($alice, $bobDevice->id), 'another user\'s device must be refused');
            self::assertNotNull(UserDevice::findByPK($bobDevice->id));

            self::assertTrue($service->revoke($alice, $aliceSecond->id));
            self::assertNull(UserDevice::findByPK($aliceSecond->id));
            self::assertSame(0, (int) RememberToken::query()->where('userDevice_id', $aliceSecond->id)->count());
        } finally {
            $this->cleanup();
        }
    }

    public function test_admin_ending_a_remembered_session_signs_it_out(): void
    {
        $this->boot();
        [$alice, $bob] = [$this->makeUser('alice'), $this->makeUser('bob')];

        $remembered = $this->makeDevice($alice, 'Chrome/3');
        $this->makeToken($alice, $remembered);
        $bobDevice = $this->makeDevice($bob, 'Firefox/2');
        orm()->getHeap()->clean();

        try {
            $end = static fn(
                int $userId,
                int $deviceId,
            ): ActionResult => ( new TerminateUserSessionAction() )(PageContext::permissive([
                'id' => $userId,
                'deviceId' => $deviceId,
            ]));

            self::assertFalse($end($alice->id, $bobDevice->id)->isOk(), 'another user\'s device must be refused');
            self::assertSame(1, $this->deviceRows($bobDevice->id));

            self::assertTrue($end($alice->id, $remembered->id)->isOk());
            self::assertSame(0, $this->deviceRows($remembered->id));
            self::assertSame(
                0,
                (int) db()->select()->from('remember_tokens')->where('userDevice_id', $remembered->id)->count(),
            );

            // The next request of that session finds its device gone and signs out.
            session()->set(SessionDeviceService::SESSION_KEY, $remembered->id);
            self::assertFalse(( new SessionDeviceService() )->isBoundDeviceAlive(User::findByPK($alice->id)));
        } finally {
            $this->cleanup();
        }
    }

    public function test_revoke_others_keeps_the_current_session_and_other_users(): void
    {
        $this->boot();
        [$alice, $bob] = [$this->makeUser('alice'), $this->makeUser('bob')];

        $current = $this->makeDevice($alice, 'Chrome/1');
        $b = $this->makeDevice($alice, 'Safari/1');
        $c = $this->makeDevice($alice, 'Edge/1');
        $this->makeToken($alice, $c);
        $bobDevice = $this->makeDevice($bob, 'Firefox/1');

        try {
            session()->set(SessionDeviceService::SESSION_KEY, $current->id);
            $service = new SessionDeviceService();

            self::assertSame(2, $service->revokeOthers($alice));
            self::assertNotNull(UserDevice::findByPK($current->id));
            self::assertNull(UserDevice::findByPK($b->id));
            self::assertNull(UserDevice::findByPK($c->id));
            self::assertNotNull(UserDevice::findByPK($bobDevice->id));
        } finally {
            $this->cleanup();
        }
    }

    public function test_two_sessions_of_one_browser_are_two_rows_and_the_others_end(): void
    {
        $this->boot();
        $alice = $this->makeUser('alice');
        $stale = $this->makeDevice($alice, 'Old/1');
        // `UpdatedAt` would overwrite the time on save: age the row in the table.
        db()->update(
            'user_devices',
            [
                'last_used_at' => new \DateTimeImmutable('-60 days'),
                'created_at' => new \DateTimeImmutable('-60 days'),
            ],
            ['id' => $stale->id],
        )->run();
        orm()->getHeap()->detach($stale);

        try {
            $service = new SessionDeviceService();

            session()->remove(SessionDeviceService::SESSION_KEY);
            $first = $service->bindCurrentSession($alice);
            session()->remove(SessionDeviceService::SESSION_KEY); // another session, same browser and address
            $second = $service->bindCurrentSession($alice);

            self::assertNotNull($first);
            self::assertNotNull($second);
            self::assertNotSame($first->id, $second->id, 'each session has its own row');
            self::assertSame($second->id, $service->bindCurrentSession($alice)?->id, 'the same session keeps its row');
            self::assertSame(
                0,
                (int) db()->select()->from('user_devices')->where('id', $stale->id)->count(),
                'a row unseen for longer than a remembered login is gone',
            );

            self::assertSame(1, $service->revokeOthers($alice));
            self::assertNull(UserDevice::findByPK($first->id));
            self::assertNotNull(UserDevice::findByPK($second->id));
        } finally {
            $this->cleanup();
        }
    }

    public function test_the_last_known_address_is_the_newest_session_and_null_without_one(): void
    {
        $this->boot();
        $alice = $this->makeUser('alice');

        try {
            self::assertNull(SessionDeviceService::lastKnownIp($alice->id));
            $old = $this->makeDevice($alice, 'Chrome/1');
            $new = $this->makeDevice($alice, 'Chrome/2');
            db()->update(
                'user_devices',
                ['ip' => '203.0.113.7', 'last_used_at' => new \DateTimeImmutable('-1 day')],
                ['id' => $old->id],
            )->run();
            db()->update('user_devices', ['ip' => '203.0.113.8'], ['id' => $new->id])->run();

            self::assertSame('203.0.113.8', SessionDeviceService::lastKnownIp($alice->id));
        } finally {
            $this->cleanup();
        }
    }

    public function test_session_of_a_deleted_device_is_dead(): void
    {
        $this->boot();
        $alice = $this->makeUser('alice');
        $device = $this->makeDevice($alice, 'Chrome/1');

        try {
            session()->set(SessionDeviceService::SESSION_KEY, $device->id);
            $service = new SessionDeviceService();

            self::assertTrue($service->isBoundDeviceAlive($alice));

            $service->revoke($alice, $device->id);

            self::assertFalse($service->isBoundDeviceAlive($alice));
        } finally {
            $this->cleanup();
        }
    }

    public function test_a_dead_remember_token_leaves_the_guest_session_alone(): void
    {
        $this->boot();
        request()->cookies->set('remember_token', 'phpunit_dead_' . bin2hex(random_bytes(8)));
        session()->set('guest_state', 'kept');

        $users = new UserService(app(AuthService::class));
        $users->authSession(true);

        self::assertFalse($users->isLoggedIn());
        self::assertSame('kept', session()->get('guest_state'), 'the login page\'s CSRF token lives here');
    }

    private function boot(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
    }

    private function makeUser(string $tag): User
    {
        $user = new User();
        $user->name = 'PHPUnit Sessions ' . $tag;
        $user->email = 'phpunit_sessions_' . $tag . '_' . bin2hex(random_bytes(6)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();

        return $this->users[] = $user;
    }

    private function makeDevice(User $user, string $agent): UserDevice
    {
        $device = new UserDevice();
        $device->user = $user;
        $device->deviceDetails = 'PHPUnit ' . $agent;
        $device->ip = '10.0.0.1';
        $device->save();

        return $device;
    }

    private function makeToken(User $user, UserDevice $device): void
    {
        $token = new RememberToken();
        $token->user = $user;
        $token->userDevice = $device;
        $token->token = hash('sha256', bin2hex(random_bytes(16)));
        $token->lastUsedAt = new \DateTimeImmutable();
        $token->saveOrFail();
    }

    private function deviceRows(int $id): int
    {
        return (int) db()->select()->from('user_devices')->where('id', $id)->count();
    }

    private function cleanup(): void
    {
        foreach ($this->users as $user) {
            foreach (RememberToken::query()->where('user_id', $user->id)->fetchAll() as $token) {
                $token->delete();
            }
            foreach (UserDevice::query()->where('user_id', $user->id)->fetchAll() as $device) {
                $device->delete();
            }
            $user->delete();
        }
        $this->users = [];
    }
}
