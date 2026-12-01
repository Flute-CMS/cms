<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\Packages\User\Services\AdminUsersService;
use Flute\Core\Api\Auth\PersonalAccessTokenService;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserDevice;
use Flute\Core\Events\UserBlockChangedEvent;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
final class UserBlockChangedEventTest extends IntegrationTestCase
{
    public function test_a_block_ends_every_session_and_token_yet_keeps_the_addresses_a_ban_reads(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $target = new User();
        $target->name = 'PHPUnit Ban ' . bin2hex(random_bytes(3));
        $target->email = 'phpunit_ban_' . bin2hex(random_bytes(4)) . '@example.test';
        $target->saveOrFail();
        $device = new UserDevice();
        $device->user = $target;
        $device->deviceDetails = 'PHPUnit';
        $device->ip = '198.51.100.' . random_int(10, 250);
        $device->saveOrFail();
        $token = app(PersonalAccessTokenService::class)->issue($target, 'phone')->plainTextToken;
        db()
            ->insert('oauth_refresh_tokens')
            ->values([
                'token' => hash('sha256', 'phpunit-ban-' . bin2hex(random_bytes(4))),
                'client_id' => 'phpunit-ban',
                'user_id' => $target->id,
                'scopes' => '[]',
                'expires_at' => date('Y-m-d H:i:s', time() + 3600),
                'created_at' => date('Y-m-d H:i:s'),
            ])
            ->run();

        $admin = new User();
        $admin->name = 'PHPUnit Banner ' . bin2hex(random_bytes(3));
        $admin->email = 'phpunit_banner_' . bin2hex(random_bytes(4)) . '@example.test';
        $admin->saveOrFail();
        user()->setCurrentUser($admin);

        try {
            ( new AdminUsersService() )->blockUser($target, ['reason' => 'test', 'blockedUntil' => null]);

            self::assertNull(UserDevice::findByPK($device->id), 'the signed-in session ends');
            self::assertNull(app(PersonalAccessTokenService::class)->resolve($token));
            self::assertCount(0, db()->select()->from('oauth_refresh_tokens')->where('user_id', $target->id));
            self::assertCount(
                1,
                db()->select()->from('user_devices')->where(['user_id' => $target->id, 'ip' => $device->ip]),
                'the address stays for the ban by address',
            );
        } finally {
            foreach (['user_blocks', 'user_devices', 'personal_access_tokens', 'oauth_refresh_tokens'] as $table) {
                db()->delete($table)->where('user_id', $target->id)->run();
            }
            db()
                ->delete('audit_logs')
                ->where('entity_id', (string) $target->id)
                ->where('entity', 'user')
                ->run();
            db()
                ->delete('users')
                ->where('id', 'IN', new \Cycle\Database\Injection\Parameter([$target->id, $admin->id]))
                ->run();
        }
    }

    public function test_blocking_and_unblocking_an_account_is_announced_after_it_is_stored(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();
        $target = new User();
        $target->name = 'PHPUnit Block ' . bin2hex(random_bytes(3));
        $target->email = 'phpunit_block_' . bin2hex(random_bytes(4)) . '@example.test';
        $target->saveOrFail();
        $admin = new User();
        $admin->name = 'PHPUnit Blocker ' . bin2hex(random_bytes(3));
        $admin->email = 'phpunit_blocker_' . bin2hex(random_bytes(4)) . '@example.test';
        $admin->saveOrFail();
        user()->setCurrentUser($admin);

        $heard = [];
        events()->addListener(UserBlockChangedEvent::NAME, static function (UserBlockChangedEvent $e) use (
            &$heard,
        ): void {
            // Stored before it is announced: a listener reading the table sees the change.
            $active = db()
                ->select()
                ->from('user_blocks')
                ->where('user_id', $e->user->id)
                ->where('is_active', true)
                ->count();
            $heard[] = [$e->user->id, $e->blocked, $active > 0];
        });
        try {
            $service = new AdminUsersService();
            $service->blockUser($target, ['reason' => 'test', 'blockedUntil' => null]);
            // A later request of the admin: the account read anew, with its blocks.
            $app->get(DatabaseConnection::class)->getOrm()->getHeap()->clean();
            $service->unblockUser(User::query()->where('id', $target->id)->load('blocksReceived')->fetchOne());

            self::assertSame([[$target->id, true, true], [$target->id, false, false]], $heard);
        } finally {
            db()->delete('user_blocks')->where('user_id', $target->id)->run();
            db()
                ->delete('audit_logs')
                ->where('entity_id', (string) $target->id)
                ->where('entity', 'user')
                ->run();
            db()
                ->delete('users')
                ->where('id', 'IN', new \Cycle\Database\Injection\Parameter([$target->id, $admin->id]))
                ->run();
        }
    }
}
