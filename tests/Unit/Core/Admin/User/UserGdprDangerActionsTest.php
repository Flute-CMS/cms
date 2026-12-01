<?php

declare(strict_types = 1);

/**
 * Pins PrivacyService through its job dispatcher seam: a pushed job means the request proceeded, none means refused.
 */

namespace Flute\Tests\Unit\Core\Admin\User;

use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Privacy\Contracts\JobDispatcherInterface;
use Flute\Core\Privacy\Jobs\EraseUserDataJob;
use Flute\Core\Privacy\Jobs\ExportUserDataJob;
use Flute\Core\Privacy\PrivacyService;
use Flute\Core\Services\AuditLogService;
use Flute\Tests\Support\FluteTestCase;

final class UserGdprDangerActionsTest extends FluteTestCase
{
    public function test_export_enqueues_export_job_for_target(): void
    {
        $target = $this->makeUser(7);

        $queue = $this->createMock(JobDispatcherInterface::class);
        $queue
            ->expects(self::once())
            ->method('push')
            ->with(ExportUserDataJob::class, self::callback(static fn(array $p): bool => $p['user_id'] === 7));

        $token = $this->privacy($queue)->requestExport($target);

        self::assertNotSame('', $token);
    }

    public function test_erase_enqueues_confirmed_erase_job_for_permitted_target(): void
    {
        $target = $this->makeUser(11);

        $queue = $this->createMock(JobDispatcherInterface::class);
        $queue
            ->expects(self::once())
            ->method('push')
            ->with(
                EraseUserDataJob::class,
                self::callback(static fn(array $p): bool => $p['user_id'] === 11 && $p['confirmed'] === true),
            );

        $enqueued = $this->privacy($queue)->requestErase($target);

        self::assertTrue($enqueued);
    }

    public function test_erase_fails_closed_for_admin_boss_target(): void
    {
        // PrivacyService fails closed for admin.boss targets: no erase job is enqueued.
        $target = $this->makeUser(1, withBoss: true);

        $queue = $this->createMock(JobDispatcherInterface::class);
        $queue->expects(self::never())->method('push');

        $enqueued = $this->privacy($queue)->requestErase($target);

        self::assertFalse($enqueued);
    }

    private function privacy(JobDispatcherInterface $queue): PrivacyService
    {
        return new PrivacyService($queue, $this->createMock(AuditLogService::class));
    }

    private function makeUser(int $id, bool $withBoss = false): User
    {
        $user = new User();
        $user->id = $id;
        $user->name = 'tester';

        if ($withBoss) {
            $permission = new Permission();
            $permission->name = 'admin.boss';

            $role = new Role();
            $role->name = 'admin';
            $role->permissions = [$permission];

            $user->roles = [$role];
        }

        return $user;
    }
}
