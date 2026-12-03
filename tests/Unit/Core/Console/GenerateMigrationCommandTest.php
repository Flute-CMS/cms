<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Console;

use Flute\Core\Console\Command\GenerateMigrationCommand;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class GenerateMigrationCommandTest extends FluteTestCase
{
    public function test_an_empty_answer_writes_nothing(): void
    {
        $before = $this->migrations();

        $interactive = $this->tester();
        $interactive->setInputs(['']);
        self::assertSame(Command::FAILURE, $interactive->execute([]));
        self::assertStringContainsString('--global or --module=<Name>', $this->text($interactive));

        $piped = $this->tester();
        self::assertSame(Command::FAILURE, $piped->execute([], ['interactive' => false]));

        self::assertSame($before, $this->migrations());
    }

    public function test_an_unknown_module_is_named_and_nothing_is_written(): void
    {
        $before = $this->migrations();
        $tester = $this->tester();

        self::assertSame(Command::FAILURE, $tester->execute(['--module' => 'ZzNoSuchModule']));
        self::assertStringContainsString('There is no module ZzNoSuchModule', $this->text($tester));
        self::assertSame($before, $this->migrations());
    }

    public function test_a_global_migration_is_scoped_to_the_tables_of_the_core(): void
    {
        self::assertSame(
            ['/site/app/Core/Database/Entities', '/site/app/Core/Modules/Payments/Entities'],
            GenerateMigrationCommand::coreDirs([
                '/site/app/Core/Database/Entities',
                '/site/app/Modules/Example/database/Entities',
                'C:\\site\\app\\Modules\\Example\\Database\\Entities',
                '/site/app/Core/Modules/Payments/Entities',
            ]),
        );
    }

    private function tester(): CommandTester
    {
        $application = new Application();
        $application->addCommand(new GenerateMigrationCommand());

        return new CommandTester($application->find('generate:migration'));
    }

    private function text(CommandTester $tester): string
    {
        return (string) preg_replace('/\s+/', ' ', $tester->getDisplay());
    }

    /** @return list<string> */
    private function migrations(): array
    {
        return glob(self::projectPath('storage/migrations') . '/*.php') ?: [];
    }
}
