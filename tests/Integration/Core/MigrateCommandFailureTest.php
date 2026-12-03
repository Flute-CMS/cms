<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Console\Command\MigrateCommand;
use Flute\Core\Database\DatabaseConnection;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/** A refusing migration must fail the command and must not be followed by «database is up to date». */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class MigrateCommandFailureTest extends IntegrationTestCase
{
    public function test_refused_migration_fails_the_command_and_is_not_reported_as_up_to_date(): void
    {
        $app = $this->bootApp();
        $real = $app->get(DatabaseConnection::class);
        $real->getOrm();

        $app->bind(DatabaseConnection::class, new class() extends DatabaseConnection {
            public function __construct()
            {
            }

            public function runMigrations(?string $directory = null, ?int $limit = null): array
            {
                throw new RuntimeException('payment_invoices has duplicate transaction_id values (tx_1).');
            }
        });

        try {
            $tester = new CommandTester(new MigrateCommand());
            $code = $tester->execute(['--no-seed' => true]);
        } finally {
            $app->bind(DatabaseConnection::class, $real);
        }

        $output = $tester->getDisplay();

        self::assertSame(Command::FAILURE, $code);
        self::assertStringContainsString('duplicate transaction_id', $output);
        self::assertStringNotContainsString('Nothing to migrate', $output);
        self::assertStringNotContainsString('up to date', $output);
    }
}
