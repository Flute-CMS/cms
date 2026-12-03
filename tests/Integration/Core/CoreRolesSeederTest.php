<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Seeders\CoreRolesSeeder;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CoreRolesSeederTest extends IntegrationTestCase
{
    public function test_a_renamed_default_role_is_not_created_again(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $admin = Role::findOne(['name' => 'admin']);
        self::assertInstanceOf(Role::class, $admin, 'the test database holds the seeded roles');
        $before = Role::query()->count();
        db()->update('roles', ['name' => 'phpunit-renamed-admin'], ['id' => $admin->id])->run();

        try {
            ( new CoreRolesSeeder() )->run();

            self::assertCount($before, db()->select()->from('roles'));
            self::assertCount(0, db()->select()->from('roles')->where('name', 'admin'));
        } finally {
            db()->update('roles', ['name' => 'admin'], ['id' => $admin->id])->run();
        }
    }
}
