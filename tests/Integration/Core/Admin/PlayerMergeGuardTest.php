<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\Packages\Players\Support\MergeGuard;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PlayerMergeGuardTest extends IntegrationTestCase
{
    public function test_a_player_of_an_account_the_actor_may_not_edit_is_not_merged(): void
    {
        $this->bootApp();
        $created = [];

        try {
            $created[] = $actorRole = $this->role(45, ['admin', 'admin.users']);
            $created[] = $bossRole = $this->role(0, ['admin.boss']);
            $created[] = $actor = $this->user([$actorRole]);
            $created[] = $boss = $this->user([$bossRole]);
            $created[] = $plain = $this->user([]);
            $created[] = $bossPlayer = $this->player($boss);
            $created[] = $plainPlayer = $this->player($plain);
            $created[] = $actorPlayer = $this->player($actor);

            user()->clearCurrentUser();
            user()->setCurrentUser($actor);

            self::assertFalse(MergeGuard::allows($actorPlayer, $bossPlayer));
            self::assertTrue(MergeGuard::allows($actorPlayer, $plainPlayer));
        } finally {
            user()->clearCurrentUser();
            foreach (array_reverse($created) as $entity) {
                $entity->delete();
            }
        }
    }

    private function player(User $user): Player
    {
        $player = new Player();
        $player->name = 'PHPUnit Merge';
        $player->saveOrFail();
        $identity = new PlayerIdentity();
        $identity->player = $player;
        $identity->type = PlayerIdentity::TYPE_USER;
        $identity->externalRef = (string) $user->id;
        $identity->saveOrFail();

        return $player;
    }

    /** @param list<string> $permissions */
    private function role(int $priority, array $permissions): Role
    {
        $role = new Role();
        $role->name = 'phpunit_merge_' . bin2hex(random_bytes(4));
        $role->priority = $priority;
        $role->save();
        foreach ($permissions as $name) {
            $role->addPermission(Permission::findOne(['name' => $name]));
        }
        $role->saveOrFail();

        return $role;
    }

    /** @param list<Role> $roles */
    private function user(array $roles): User
    {
        $user = new User();
        $user->name = 'PHPUnit Merge';
        $user->email = 'phpunit_merge_' . bin2hex(random_bytes(4)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();
        foreach ($roles as $role) {
            $user->addRole($role);
        }
        $user->saveOrFail();

        return $user;
    }
}
