<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Database\DatabaseInterface;
use Cycle\Migrations\Capsule;
use Flute\Core\Database\DatabaseConnection;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class TwoFactorSecretMigrationDownTest extends IntegrationTestCase
{
    public function test_rolling_back_refuses_to_cut_encrypted_secrets(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();
        $db = $app->get(DatabaseInterface::class);
        $id = (int) $db->select('id')->from('users')->orderBy('id')->limit(1)->run()->fetchColumn();
        $before = $db->select('two_factor_secret')->from('users')->where('id', $id)->run()->fetchColumn();
        $db->update('users', ['two_factor_secret' => str_repeat('a', 256)], ['id' => $id])->run();

        $file = glob(self::projectPath('app/Core/Database/Migrations/20261016.001305_*two_factor_secret.php'))[0];
        require_once $file;
        $migration = ( new \Migration\OrmDefaultUsersTwoFactorSecretText() )->withCapsule(new Capsule($db));

        try {
            $migration->down();
            self::fail('down() narrowed a column holding 256-character secrets');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('longer than 255', $e->getMessage());
        } finally {
            $db->update('users', ['two_factor_secret' => $before], ['id' => $id])->run();
        }

        self::assertSame('text', strtolower($db->table('users')->getColumns()['two_factor_secret']->getInternalType()));
    }
}
