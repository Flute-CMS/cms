<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\ActiveRecord\Facade;
use Cycle\ORM\Command\CommandInterface;
use Cycle\ORM\Transaction\RunnerInterface;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Support\RecoveringEntityManager;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;

/**
 * A deadlock ends the whole transaction, so the savepoint rollback throws too; the shared entity manager must still take the next save.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class EntityManagerRecoveryTest extends IntegrationTestCase
{
    private ?int $userId = null;

    public function test_a_save_whose_rollback_also_fails_does_not_refuse_the_next_save(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();

        $runner = new class implements RunnerInterface {
            public function run(CommandInterface $command): void
            {
                throw new RuntimeException('1213 Deadlock found');
            }

            public function complete(): void
            {
            }

            public function rollback(): void
            {
                throw new RuntimeException('SAVEPOINT does not exist');
            }

            public function count(): int
            {
                return 0;
            }
        };

        $manager = Facade::getEntityManager();
        self::assertInstanceOf(RecoveringEntityManager::class, $manager);

        try {
            $manager->persist($this->user());
            $manager->run(true, $runner);
            self::fail('The failed save must throw.');
        } catch (RuntimeException $e) {
            self::assertSame('SAVEPOINT does not exist', $e->getMessage());
        }

        $user = $this->user();
        $user->saveOrFail();
        $this->userId = $user->id;

        self::assertGreaterThan(0, $user->id);
    }

    protected function tearDown(): void
    {
        if ($this->userId !== null) {
            db()->delete('users', ['id' => $this->userId])->run();
        }

        parent::tearDown();
    }

    private function user(): User
    {
        $user = new User();
        $user->name = 'PHPUnit Recovery';
        $user->email = 'phpunit_recovery_' . bin2hex(random_bytes(6)) . '@example.test';
        $user->verified = true;
        $user->approved = true;

        return $user;
    }
}
