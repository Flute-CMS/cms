<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateInterval;
use DateTimeImmutable;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\AvatarFrame;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserCosmetic;
use Flute\Core\Database\Entities\UserRole;
use Flute\Core\Enums\CosmeticKind;
use Flute\Core\Events\GrantExpiredEvent;
use Flute\Core\Events\GrantExpiringEvent;
use Flute\Core\Events\UserRolesChangedEvent;
use Flute\Core\Listeners\DiscordRolesListener;
use Flute\Core\Services\CosmeticShopService;
use Flute\Core\Services\GrantService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class GrantServiceIntegrationTest extends IntegrationTestCase
{
    private ?User $user = null;

    private ?Role $role = null;

    private ?AvatarFrame $frame = null;

    /** @var list<string> */
    private array $events = [];

    /** @var list<array{0: string, 1: list<int>, 2: list<int>}> cause, added, removed */
    private array $roleChanges = [];

    public function test_grant_extend_revoke_role(): void
    {
        $this->boot();
        $grants = new GrantService();

        $row = $grants->grantRole($this->user, $this->role, new DateInterval('P10D'));
        self::assertEqualsWithDelta(
            ( new DateTimeImmutable('+10 days') )->getTimestamp(),
            $row->expiresAt->getTimestamp(),
            5,
        );

        // Renewal adds to the current (future) expiry, not to now.
        $row = $grants->extendRole($this->user, $this->role, new DateInterval('P30D'));
        self::assertEqualsWithDelta(
            ( new DateTimeImmutable('+40 days') )->getTimestamp(),
            $row->expiresAt->getTimestamp(),
            5,
        );

        // A lapsed grant renews from now.
        $grants->grantRole($this->user, $this->role, new DateTimeImmutable('-2 days'));
        $row = $grants->extendRole($this->user, $this->role, new DateInterval('P7D'));
        self::assertEqualsWithDelta(
            ( new DateTimeImmutable('+7 days') )->getTimestamp(),
            $row->expiresAt->getTimestamp(),
            5,
        );

        // Permanent stays permanent on extend.
        $grants->grantRole($this->user, $this->role);
        self::assertNull($grants->extendRole($this->user, $this->role, new DateInterval('P7D'))->expiresAt);
        self::assertSame([], GrantService::roleExpiries($this->user));

        self::assertTrue($grants->revokeRole($this->user, $this->role));
        self::assertFalse($grants->revokeRole($this->user, $this->role));
        self::assertSame(0, $this->roleRows());
    }

    public function test_role_set_changes_are_announced_once_each(): void
    {
        $this->boot();
        $grants = new GrantService();
        $id = (int) $this->role->id;

        $grants->grantRole($this->user, $this->role, new DateInterval('P10D'));
        $grants->extendRole($this->user, $this->role, new DateInterval('P30D'));
        $grants->grantRole($this->user, $this->role);
        self::assertSame([['grant', [$id], []]], $this->roleChanges, 're-timing a held role is not a change');

        $grants->revokeRole($this->user, $this->role);
        $grants->revokeRole($this->user, $this->role);
        self::assertSame([['grant', [$id], []], ['grant', [], [$id]]], $this->roleChanges);

        $this->roleChanges = [];
        $grants->grantRole($this->user, $this->role, new DateTimeImmutable('+1 hour'));
        $grants->processExpiries(new DateTimeImmutable('+2 hours'));
        self::assertSame([['grant', [$id], []], ['expired', [], [$id]]], $this->roleChanges);
    }

    public function test_discord_sync_listens_to_role_changes(): void
    {
        $this->boot();

        self::assertContains(
            [DiscordRolesListener::class, 'handle'],
            events()->getListeners(UserRolesChangedEvent::NAME),
        );
    }

    public function test_expiry_job_warns_once_then_removes_and_is_idempotent(): void
    {
        $this->boot();
        $grants = new GrantService();
        $grants->grantRole($this->user, $this->role, new DateTimeImmutable('+2 days'));

        $now = new DateTimeImmutable();
        self::assertSame(['warned' => 1, 'expired' => 0], $this->onlyMine($grants->processExpiries($now)));
        self::assertSame(['warned' => 0, 'expired' => 0], $this->onlyMine($grants->processExpiries($now)));
        self::assertSame([GrantExpiringEvent::NAME], $this->events);

        $later = $now->add(new DateInterval('P3D'));
        self::assertSame(['warned' => 0, 'expired' => 1], $this->onlyMine($grants->processExpiries($later)));
        self::assertSame(['warned' => 0, 'expired' => 0], $this->onlyMine($grants->processExpiries($later)));
        self::assertSame([GrantExpiringEvent::NAME, GrantExpiredEvent::NAME], $this->events);
        self::assertSame(0, $this->roleRows());
    }

    public function test_renewal_rearms_the_warning(): void
    {
        $this->boot();
        $grants = new GrantService();
        $grants->grantRole($this->user, $this->role, new DateTimeImmutable('+1 day'));
        $grants->processExpiries();

        $row = $grants->extendRole($this->user, $this->role, new DateInterval('P30D'));
        self::assertNull($row->warnedAt);
    }

    public function test_time_limited_cosmetic_expires_and_unequips(): void
    {
        $this->boot();
        $grants = new GrantService();
        $grants->grantCosmetic($this->user, CosmeticKind::ProfileFrame, $this->frame->id, new DateInterval('PT1H'));
        self::assertTrue(CosmeticShopService::equip($this->user, CosmeticKind::ProfileFrame, $this->frame->id));

        $result = $grants->processExpiries(new DateTimeImmutable('+2 hours'));

        self::assertGreaterThanOrEqual(1, $result['expired']);
        self::assertFalse(CosmeticShopService::owns($this->user, CosmeticKind::ProfileFrame, $this->frame->id));
        self::assertNull(User::query()->where('id', $this->user->id)->fetchOne()->profileFrameId);
        self::assertContains(GrantExpiredEvent::NAME, $this->events);
    }

    protected function tearDown(): void
    {
        if ($this->user !== null) {
            foreach (UserRole::findAll(['user_id' => $this->user->id]) as $row) {
                $row->delete();
            }
            foreach (UserCosmetic::query()->where(['user_id' => $this->user->id])->fetchAll() as $row) {
                $row->delete();
            }
            $this->user->delete();
        }
        $this->role?->delete();
        $this->frame?->delete();

        parent::tearDown();
    }

    private function boot(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();

        $user = new User();
        $user->name = 'PHPUnit Grants';
        $user->email = 'phpunit_grant_' . bin2hex(random_bytes(6)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->saveOrFail();
        $this->user = $user;

        $role = new Role();
        $role->name = 'phpunit_timed_' . bin2hex(random_bytes(4));
        $role->priority = 3;
        $role->saveOrFail();
        $this->role = $role;

        $frame = new AvatarFrame();
        $frame->name = 'phpunit-timed-frame';
        $frame->image = 'assets/img/profile-frames/starter/sakura.svg';
        $frame->kind = AvatarFrame::KIND_PROFILE;
        $frame->price = 10.0;
        $frame->active = true;
        $frame->saveOrFail();
        $this->frame = $frame;

        // Record only this test's events; other rows in the shared DB may lapse too.
        $mine = fn(GrantExpiringEvent|GrantExpiredEvent $e) => $e->user->id === $this->user->id
            ? ( $this->events[] = $e::NAME )
            : null;
        events()->addListener(GrantExpiringEvent::NAME, $mine);
        events()->addListener(GrantExpiredEvent::NAME, $mine);
        events()->addListener(UserRolesChangedEvent::NAME, function (UserRolesChangedEvent $e): void {
            if ($e->user->id === $this->user->id) {
                $this->roleChanges[] = [$e->cause->value, $e->added, $e->removed];
            }
        });
    }

    /**
     * Sweep is global: counts only this user's events since the last call, so shared-DB rows cannot flake it.
     *
     * @param array{warned: int, expired: int} $sweep
     *
     * @return array{warned: int, expired: int}
     */
    private function onlyMine(array $sweep): array
    {
        $counts = array_count_values($this->events) + [GrantExpiringEvent::NAME => 0, GrantExpiredEvent::NAME => 0];
        $now = ['warned' => $counts[GrantExpiringEvent::NAME], 'expired' => $counts[GrantExpiredEvent::NAME]];
        $delta = [
            'warned' => $now['warned'] - $this->seen['warned'],
            'expired' => $now['expired'] - $this->seen['expired'],
        ];
        $this->seen = $now;
        self::assertGreaterThanOrEqual($delta['warned'], $sweep['warned']);
        self::assertGreaterThanOrEqual($delta['expired'], $sweep['expired']);

        return $delta;
    }

    /** @var array{warned: int, expired: int} */
    private array $seen = ['warned' => 0, 'expired' => 0];

    private function roleRows(): int
    {
        return count(UserRole::findAll(['user_id' => $this->user->id]));
    }
}
