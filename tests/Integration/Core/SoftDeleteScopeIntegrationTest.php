<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\ActiveRecord\Facade;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\DatabaseManager;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Scope\SoftDeleteScope;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Soft-delete privacy: a deleted row stays in the table but is hidden from every default read path, and still reachable via withTrashed()/onlyTrashed().
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SoftDeleteScopeIntegrationTest extends IntegrationTestCase
{
    public function test_soft_deleted_user_is_hidden_by_default_but_reachable_with_trashed(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();
        $db = $app->get(DatabaseManager::class)->database();

        $scope = Facade::getOrm()->getSource(User::class)->getScope();
        self::assertInstanceOf(SoftDeleteScope::class, $scope, 'user role must have the SoftDeleteScope wired');

        $email = 'phpunit_sd_' . bin2hex(random_bytes(6)) . '@example.test';
        $login = 'phpunit_sd_' . bin2hex(random_bytes(5));

        try {
            $user = new User();
            $user->name = 'PHPUnit SoftDelete';
            $user->login = $login;
            $user->email = $email;
            $user->verified = true;
            $user->approved = true;
            $user->balance = 0.0;
            $user->save();

            $id = $user->id;
            self::assertGreaterThan(0, $id);

            self::assertInstanceOf(User::class, User::findByPK($id));

            $user->delete();

            // The table() builder applies the configured table prefix.
            $raw = $db->table('users')->select('id', 'deleted_at')->where('id', $id)->fetchAll();
            self::assertCount(1, $raw, 'row must physically remain in the table after soft delete');
            self::assertNotNull($raw[0]['deleted_at'], 'deleted_at must be set on the soft-deleted row');

            self::assertNull(User::findByPK($id), 'findByPK must not return a soft-deleted user');
            self::assertNull(
                User::query()->where('id', $id)->fetchOne(),
                'default query must not return a soft-deleted user',
            );

            $defaultIds = [];
            foreach (User::findAll() as $row) {
                $defaultIds[] = $row->id;
            }
            self::assertNotContains($id, $defaultIds, 'findAll must exclude soft-deleted users');

            self::assertNull(
                rep(User::class)->select()->where('id', $id)->fetchOne(),
                'repository select must not return a soft-deleted user',
            );

            $trashed = User::withTrashed()->where('id', $id)->fetchOne();
            self::assertInstanceOf(User::class, $trashed, 'withTrashed must surface the soft-deleted user');
            self::assertSame($id, $trashed->id);
            self::assertNotNull($trashed->deletedAt);

            $only = User::onlyTrashed()->where('id', $id)->fetchOne();
            self::assertInstanceOf(User::class, $only);

            $repoTrashed = rep(User::class)->withTrashed()->where('id', $id)->fetchOne();
            self::assertInstanceOf(User::class, $repoTrashed);
        } finally {
            // Hard-delete the throwaway row directly so no soft-deleted residue is left.
            $leftover = User::withTrashed()->where('email', $email)->fetchOne();
            if ($leftover instanceof User) {
                $db->table('users')->delete(['id' => $leftover->id])->run();
            }
        }
    }
}
