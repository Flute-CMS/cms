<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\AuditLog;
use Flute\Core\Database\Entities\User;
use Flute\Core\Journal\Sources\AuditLogJournalSource;
use Flute\Core\Journal\Values\JournalQuery;
use Flute\Core\Services\AuditLogService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AuditLogIntegrationTest extends IntegrationTestCase
{
    public function test_audit_log_service_writes_append_only_event_to_real_database(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        $email = 'phpunit_audit_' . bin2hex(random_bytes(8)) . '@example.test';
        $entityId = 'marketplace-' . bin2hex(random_bytes(8));

        $this->deleteAuditLogs($entityId);
        $this->deleteUserByEmail($email);

        try {
            $user = new User();
            $user->name = 'PHPUnit Audit';
            $user->email = $email;
            $user->verified = true;
            $user->approved = true;
            $user->save();

            $entry = app(AuditLogService::class)->record(
                'marketplace.module_install.success',
                'marketplace.module',
                $entityId,
                [
                    'module_key' => 'PHPUnitModule',
                    'nested' => ['kept' => true],
                ],
                $user,
                '203.0.113.10',
            );

            self::assertInstanceOf(AuditLog::class, $entry);

            $stored = AuditLog::query()->where(['entityId' => $entityId])->fetchOne();
            self::assertInstanceOf(AuditLog::class, $stored);
            self::assertSame('marketplace.module_install.success', $stored->action);
            self::assertSame('marketplace.module', $stored->entity);
            self::assertSame($entityId, $stored->entityId);
            self::assertSame('203.0.113.10', $stored->ip);
            self::assertInstanceOf(User::class, $stored->actor);
            self::assertSame($user->id, $stored->actor->id);
            self::assertSame(
                [
                    'module_key' => 'PHPUnitModule',
                    'nested' => ['kept' => true],
                ],
                $stored->getPayload(),
            );
        } finally {
            $this->deleteAuditLogs($entityId);
            $this->deleteUserByEmail($email);
        }
    }

    public function test_a_row_the_database_refused_is_reported_as_null(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        $entityId = 'refused-' . bin2hex(random_bytes(8));

        $entry = app(AuditLogService::class)->record('phpunit.refused', 'phpunit', $entityId, ip: str_repeat('9', 300));

        $this->assertNull($entry);
        $this->assertNull(AuditLog::findOne(['entityId' => $entityId]));
    }

    public function test_the_signed_in_user_is_the_actor_and_nobody_without_one(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        $email = 'phpunit_audit_actor_' . bin2hex(random_bytes(8)) . '@example.test';
        $asUser = 'actor-' . bin2hex(random_bytes(8));
        $asNobody = 'nobody-' . bin2hex(random_bytes(8));
        $asNamed = 'named-' . bin2hex(random_bytes(8));
        $otherEmail = 'phpunit_audit_named_' . bin2hex(random_bytes(8)) . '@example.test';

        try {
            $user = $this->actor($email);
            $named = $this->actor($otherEmail);

            user()->setCurrentUser($user, announce: false);
            app(AuditLogService::class)->record('phpunit.actor', 'phpunit', $asUser);
            app(AuditLogService::class)->record('phpunit.actor', 'phpunit', $asNamed, actor: $named);
            user()->clearCurrentUser();
            app(AuditLogService::class)->record('phpunit.actor', 'phpunit', $asNobody);

            self::assertSame($user->id, AuditLog::findOne(['entityId' => $asUser])?->actor?->id);
            self::assertSame($named->id, AuditLog::findOne(['entityId' => $asNamed])?->actor?->id);
            $anonymous = AuditLog::findOne(['entityId' => $asNobody]);
            self::assertInstanceOf(AuditLog::class, $anonymous);
            self::assertNull($anonymous->actor);
        } finally {
            user()->clearCurrentUser();
            $this->deleteAuditLogs($asUser);
            $this->deleteAuditLogs($asNobody);
            $this->deleteAuditLogs($asNamed);
            $this->deleteUserByEmail($email);
            $this->deleteUserByEmail($otherEmail);
        }
    }

    private function actor(string $email): User
    {
        $user = new User();
        $user->name = 'PHPUnit Audit Actor';
        $user->email = $email;
        $user->verified = true;
        $user->approved = true;
        $user->save();

        return $user;
    }

    public function test_the_journal_finds_a_record_by_the_name_its_payload_carries(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        $entityId = 'named-' . bin2hex(random_bytes(8));
        $name = 'Кубок ' . bin2hex(random_bytes(4));
        $this->deleteAuditLogs($entityId);

        try {
            app(AuditLogService::class)->record('example.thing.created', 'example_thing', $entityId, [
                'name' => $name,
                'slug' => 'cup-' . $entityId,
                'input' => ['token' => 'zzq' . $entityId],
            ]);
            $source = app(AuditLogJournalSource::class);

            $found = $source->page(new JournalQuery(search: mb_strtolower($name), filters: ['event' => 'all']));
            self::assertSame(1, $found->total);

            $byAddress = $source->page(new JournalQuery(search: 'cup-' . $entityId, filters: ['event' => 'all']));
            self::assertSame(1, $byAddress->total);

            $noise = $source->page(new JournalQuery(search: 'zzq' . $entityId, filters: ['event' => 'all']));
            self::assertSame(0, $noise->total, 'request input kept in the payload is not searched');
        } finally {
            $this->deleteAuditLogs($entityId);
        }
    }

    private function deleteAuditLogs(string $entityId): void
    {
        foreach (AuditLog::query()->where(['entityId' => $entityId])->fetchAll() as $entry) {
            if ($entry instanceof AuditLog) {
                $entry->delete();
            }
        }
    }

    private function deleteUserByEmail(string $email): void
    {
        $user = User::query()->where(['email' => $email])->fetchOne();
        if ($user instanceof User) {
            $user->delete();
        }
    }
}
