<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Console\Command\DemoSeedCommand;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class DemoSeedCommandTest extends IntegrationTestCase
{
    public function test_it_refuses_outside_development_mode_even_though_the_console_counts_as_debug(): void
    {
        $this->bootApp();
        config()->set('app.development_mode', false);
        self::assertTrue(is_debug());

        $tester = new CommandTester(new DemoSeedCommand());

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('development', $tester->getDisplay());
        self::assertStringNotContainsString('players:', $tester->getDisplay());
    }

    public function test_it_seeds_in_development_mode(): void
    {
        $this->bootApp();
        config()->set('app.development_mode', true);

        $tester = new CommandTester(new DemoSeedCommand());

        self::assertSame(Command::SUCCESS, $tester->execute(['--only' => 'no-such-owner']));
        self::assertStringContainsString('players:', $tester->getDisplay());
    }
}
