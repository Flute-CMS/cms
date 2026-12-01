<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Database\Injection\Parameter;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\DatabaseManager;
use Flute\Core\Database\DatabaseTimingLogger;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The hot user list eager-loads roles.permissions, so the permission render must not lazy-load per row: the query count stays constant (no N+1).
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class UserListNPlusOneIntegrationTest extends IntegrationTestCase
{
    public function test_eager_loaded_user_list_uses_a_constant_query_count_regardless_of_size(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();
        $db = $app->get(DatabaseManager::class)->database();

        $emails = [];
        $ids = [];

        // Every row carries a role with a permission: a page of users without roles skips the permission query,
        // and the two pages would differ by what other rows happen to be in the table.
        $role = Role::query()->where('permissions.name', 'admin.boss')->fetchOne();
        self::assertInstanceOf(Role::class, $role);

        try {
            // Seed enough users that the "large" page genuinely returns more rows
            // than the "small" page — otherwise the comparison proves nothing.
            for ($i = 0; $i < 4; $i++) {
                $email = 'phpunit_npo_' . bin2hex(random_bytes(6)) . '@example.test';
                $user = new User();
                $user->name = 'PHPUnit N+1 ' . $i;
                $user->login = 'phpunit_npo_' . bin2hex(random_bytes(5));
                $user->email = $email;
                $user->verified = true;
                $user->approved = true;
                $user->balance = 0.0;
                $user->addRole($role);
                $user->save();
                $emails[] = $email;
                $ids[] = $user->id;
            }

            $repo = rep(User::class);

            $own = static fn() => $repo
                ->select()
                ->where('email', 'IN', new Parameter($emails))
                ->load('roles.permissions');

            DatabaseTimingLogger::reset();
            $own()->limit(2)->fetchAll();
            $smallPageQueries = DatabaseTimingLogger::getTotalCount();

            DatabaseTimingLogger::reset();
            $largePage = $own()->limit(50)->fetchAll();
            $largePageQueries = DatabaseTimingLogger::getTotalCount();

            self::assertGreaterThan(2, count($largePage), 'need >2 users for the comparison to be meaningful');
            self::assertGreaterThan(
                0,
                $smallPageQueries,
                'the query counter must be active in the integration harness',
            );
            self::assertSame(
                $smallPageQueries,
                $largePageQueries,
                sprintf(
                    'eager-loaded user list must keep a constant query count regardless of page size (no N+1); '
                    . 'got %d queries for 2 rows vs %d for the full page',
                    $smallPageQueries,
                    $largePageQueries,
                ),
            );
        } finally {
            if ($ids !== []) {
                $db->table('user_roles')->delete()->where('user_id', 'IN', new Parameter($ids))->run();
            }
            foreach ($emails as $email) {
                $db->table('users')->delete(['email' => $email])->run();
            }
        }
    }
}
