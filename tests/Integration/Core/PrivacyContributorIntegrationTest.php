<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Notification;
use Flute\Core\Database\Entities\User;
use Flute\Core\Privacy\Jobs\EraseUserDataJob;
use Flute\Core\Privacy\Jobs\ExportUserDataJob;
use Flute\Core\Privacy\Support\GdprPaths;
use Flute\Core\Privacy\Support\TableSections;
use Flute\Core\Services\AuditLogService;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;

/**
 * A module's personal data joins the export archive and the erasure: one broken
 * contributor never empties the archive, and never leaves an account half erased.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PrivacyContributorIntegrationTest extends IntegrationTestCase
{
    public function test_export_carries_module_sections_and_names_the_ones_that_failed(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();
        $db = $app->get(DatabaseInterface::class);

        $email = 'phpunit_pdc_exp_' . bin2hex(random_bytes(8)) . '@example.test';
        $userId = $this->seedUser($email);
        $path = GdprPaths::exportFile($userId, 'tokpdc');

        $surfaces = $app->get(SurfaceRegistry::class);
        $surfaces->add(SurfaceKeys::PRIVACY_CONTRIBUTOR, new PrivacyProbeContributor('unit_demo', ['orders' => [7]]));
        $surfaces->add(SurfaceKeys::PRIVACY_CONTRIBUTOR, new PrivacyProbeContributor('unit_broken', null));
        $surfaces->add(SurfaceKeys::PRIVACY_CONTRIBUTOR, new PrivacyProbeContributor('profile', ['email' => 'forged']));
        $surfaces->add(SurfaceKeys::PRIVACY_CONTRIBUTOR, new \stdClass());

        try {
            $app->get(ExportUserDataJob::class)->handle(['user_id' => $userId, 'token' => 'tokpdc']);

            $archive = json_decode((string) file_get_contents($path), true);

            self::assertSame(['orders' => [7], 'for' => $userId], $archive['data']['unit_demo']);
            self::assertSame($email, $archive['data']['profile']['email'], 'a module cannot replace a core section');
            self::assertArrayNotHasKey('unit_broken', $archive['data']);
            // Contributors of the modules installed beside the core may fail on their own tables.
            self::assertSame(
                ['unit_broken', 'profile'],
                array_values(array_intersect($archive['incomplete'], ['unit_broken', 'profile'])),
            );
            self::assertArrayHasKey('consents', $archive['data']);
        } finally {
            @unlink($path);
            $this->purgeUser($db, $userId);
        }
    }

    public function test_a_core_section_that_cannot_be_read_is_named_incomplete(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();
        $db = $app->get(DatabaseInterface::class);

        $email = 'phpunit_pdc_core_' . bin2hex(random_bytes(8)) . '@example.test';
        $userId = $this->seedUser($email);
        $path = GdprPaths::exportFile($userId, 'tokpdccore');
        $broken = $this->createStub(DatabaseInterface::class);
        $broken->method('select')->willThrowException(new RuntimeException('table is gone'));
        $job = new ExportUserDataJob(
            $app->get(AuditLogService::class),
            $app->get(SurfaceRegistry::class),
            new TableSections($broken),
        );

        try {
            $job->handle(['user_id' => $userId, 'token' => 'tokpdccore']);

            $archive = json_decode((string) file_get_contents($path), true);

            self::assertSame($email, $archive['data']['profile']['email']);
            self::assertContains('payments', $archive['incomplete']);
            self::assertContains('comments', $archive['incomplete']);
            self::assertNotContains('profile', $archive['incomplete']);
        } finally {
            @unlink($path);
            $this->purgeUser($db, $userId);
        }
    }

    public function test_erase_runs_contributors_in_its_transaction_and_a_throw_undoes_everything(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();
        $db = $app->get(DatabaseInterface::class);
        $prefix = (string) $db->getPrefix();

        $email = 'phpunit_pdc_era_' . bin2hex(random_bytes(8)) . '@example.test';
        $userId = $this->seedUser($email);
        $this->seedNotification($userId);

        $seen = static fn(): int => (int) $db->query(
            "SELECT COUNT(*) AS c FROM `{$prefix}notifications` WHERE `user_id` = ?",
            [$userId],
        )->fetch()['c'];

        $cleaner = new PrivacyProbeContributor('unit_demo', [], static function (User $user) use ($db, $prefix): void {
            $db->execute("UPDATE `{$prefix}notifications` SET `title` = 'erased by module' WHERE `user_id` = ?", [
                $user->id,
            ]);
        });
        $broken = new PrivacyProbeContributor(
            'unit_broken',
            [],
            static fn() => throw new RuntimeException('module down'),
        );

        $surfaces = $app->get(SurfaceRegistry::class);
        $surfaces->add(SurfaceKeys::PRIVACY_CONTRIBUTOR, $cleaner, 10);
        $surfaces->add(SurfaceKeys::PRIVACY_CONTRIBUTOR, $broken, 20);

        try {
            try {
                $app->get(EraseUserDataJob::class)->handle(['user_id' => $userId, 'confirmed' => true]);
                self::fail('A failing contributor must fail the erasure so the queue retries it.');
            } catch (RuntimeException $e) {
                self::assertSame('module down', $e->getMessage());
            }

            self::assertSame(1, $cleaner->erased);
            self::assertSame(1, $seen(), 'the core rows are back');
            $row = $db->query("SELECT `email` FROM `{$prefix}users` WHERE `id` = ?", [$userId])->fetch();
            self::assertSame($email, $row['email'], 'the account is not half erased');
            $title = $db->query("SELECT `title` FROM `{$prefix}notifications` WHERE `user_id` = ?", [$userId])->fetch();
            self::assertSame('PHPUnit PDC', $title['title'], 'the module write was undone with the rest');

            $broken->onErase = null;
            $app->get(EraseUserDataJob::class)->handle(['user_id' => $userId, 'confirmed' => true]);

            self::assertSame(2, $cleaner->erased);
            self::assertSame($userId, $cleaner->lastUserId);
            self::assertSame(0, $seen());
            $row = $db->query("SELECT `email` FROM `{$prefix}users` WHERE `id` = ?", [$userId])->fetch();
            self::assertNull($row['email']);
        } finally {
            $this->purgeUser($db, $userId);
        }
    }

    private function seedUser(string $email): int
    {
        $user = new User();
        $user->name = 'PHPUnit PDC';
        $user->email = $email;
        $user->login = $email;
        $user->verified = true;
        $user->approved = true;
        $user->balance = 0.0;
        $user->save();

        $stored = User::query()->where('email', $email)->fetchOne();
        self::assertInstanceOf(User::class, $stored);

        return $stored->id;
    }

    private function seedNotification(int $userId): void
    {
        $notification = new Notification();
        $notification->title = 'PHPUnit PDC';
        $notification->content = 'personal';
        $notification->type = 'text';
        $notification->user = User::findByPK($userId);
        $notification->save();
    }

    private function purgeUser(DatabaseInterface $db, int $userId): void
    {
        $prefix = (string) $db->getPrefix();

        foreach (['notifications', 'user_roles'] as $table) {
            $db->execute("DELETE FROM `{$prefix}{$table}` WHERE `user_id` = ?", [$userId]);
        }

        $db->execute(
            "DELETE FROM `{$prefix}audit_logs` WHERE `entity` = 'user' AND `entity_id` = ?",
            [
                (string) $userId,
            ],
        );
        $db->execute("DELETE FROM `{$prefix}users` WHERE `id` = ?", [$userId]);
    }
}
