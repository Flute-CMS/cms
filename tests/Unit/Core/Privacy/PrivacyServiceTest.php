<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Privacy;

use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Privacy\Contracts\JobDispatcherInterface;
use Flute\Core\Privacy\Jobs\EraseUserDataJob;
use Flute\Core\Privacy\Jobs\ExportUserDataJob;
use Flute\Core\Privacy\PrivacyService;
use Flute\Core\Privacy\Support\GdprPaths;
use Flute\Core\Services\AuditLogService;
use Flute\Tests\Support\FluteTestCase;

/**
 * Enqueues the right job with a primitive payload, audits the request, and refuses admin.boss.
 */
final class PrivacyServiceTest extends FluteTestCase
{
    public function test_request_export_audits_and_enqueues_export_job(): void
    {
        $user = $this->makeUser(7);

        $queue = $this->createMock(JobDispatcherInterface::class);
        $queue
            ->expects(self::once())
            ->method('push')
            ->with(
                ExportUserDataJob::class,
                self::callback(
                    static fn(array $payload): bool => (
                        $payload['user_id'] === 7
                        && is_string($payload['token'])
                        && $payload['token'] !== ''
                    ),
                ),
            );

        $audit = $this->createMock(AuditLogService::class);
        $audit->expects(self::once())->method('record')->with('privacy.export_requested', 'user', 7, self::anything());

        $service = new PrivacyService($queue, $audit);
        $token = $service->requestExport($user);

        self::assertNotSame('', $token);
    }

    public function test_request_export_reuses_supplied_token(): void
    {
        $user = $this->makeUser(9);

        $queue = $this->createMock(JobDispatcherInterface::class);
        $queue
            ->expects(self::once())
            ->method('push')
            ->with(ExportUserDataJob::class, ['user_id' => 9, 'token' => 'abc123']);

        $service = new PrivacyService($queue, $this->createMock(AuditLogService::class));

        self::assertSame('abc123', $service->requestExport($user, 'abc123'));
    }

    public function test_request_erase_enqueues_confirmed_erase_job(): void
    {
        $user = $this->makeUser(11);

        $queue = $this->createMock(JobDispatcherInterface::class);
        $queue
            ->expects(self::once())
            ->method('push')
            ->with(
                EraseUserDataJob::class,
                self::callback(
                    static fn(array $payload): bool => $payload['user_id'] === 11 && $payload['confirmed'] === true,
                ),
            );

        $audit = $this->createMock(AuditLogService::class);
        $audit->expects(self::once())->method('record')->with('privacy.erase_requested', 'user', 11, self::anything());

        $service = new PrivacyService($queue, $audit);

        self::assertTrue($service->requestErase($user));
    }

    public function test_request_erase_refuses_protected_admin_boss_account(): void
    {
        $user = $this->makeUser(1, withBoss: true);

        $queue = $this->createMock(JobDispatcherInterface::class);
        $queue->expects(self::never())->method('push');

        $audit = $this->createMock(AuditLogService::class);
        $audit->expects(self::once())->method('record')->with('privacy.erase_refused', 'user', 1, self::anything());

        $service = new PrivacyService($queue, $audit);

        self::assertFalse($service->requestErase($user));
    }

    public function test_self_export_is_limited_to_one_request_per_day(): void
    {
        $user = $this->makeUser(987_001);
        $stamp = GdprPaths::requestStamp($user->id);
        @unlink($stamp);

        $queue = $this->createMock(JobDispatcherInterface::class);
        $queue
            ->expects(self::exactly(2))
            ->method('push')
            ->with(
                ExportUserDataJob::class,
                self::callback(
                    static fn(array $payload): bool => $payload['notify'] === true && $payload['user_id'] === 987_001,
                ),
            );
        $service = new PrivacyService($queue, $this->createMock(AuditLogService::class));

        try {
            $now = 1_800_000_000;
            self::assertNotNull($service->requestSelfExport($user, $now));
            self::assertNull($service->requestSelfExport($user, $now + 60), 'second request within a day is refused');
            self::assertNull($service->requestSelfExport($user, $now + PrivacyService::SELF_EXPORT_WINDOW - 1));
            self::assertNotNull($service->requestSelfExport($user, $now + PrivacyService::SELF_EXPORT_WINDOW));
        } finally {
            @unlink($stamp);
        }
    }

    public function test_self_export_limit_is_per_user(): void
    {
        $first = $this->makeUser(987_002);
        $second = $this->makeUser(987_003);
        @unlink(GdprPaths::requestStamp($first->id));
        @unlink(GdprPaths::requestStamp($second->id));

        $service = new PrivacyService(
            $this->createMock(JobDispatcherInterface::class),
            $this->createMock(AuditLogService::class),
        );

        try {
            self::assertNotNull($service->requestSelfExport($first, 1_800_000_000));
            self::assertNotNull($service->requestSelfExport($second, 1_800_000_000));
        } finally {
            @unlink(GdprPaths::requestStamp($first->id));
            @unlink(GdprPaths::requestStamp($second->id));
        }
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
