<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Installer;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Modules\Installer\Middlewares\IsInstalledMiddleware;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\ModerationHarness;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use ReflectionMethod;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ExistingInstallProbeTest extends IntegrationTestCase
{
    use ModerationHarness;

    public function test_a_database_that_holds_users_is_an_existing_install(): void
    {
        $this->bootApp('/')->get(DatabaseConnection::class)->getOrm();

        try {
            $this->account(0);

            $probe = new ReflectionMethod(IsInstalledMiddleware::class, 'hasExistingInstallData');

            self::assertTrue($probe->invoke(new IsInstalledMiddleware()));
        } finally {
            $this->dropCreated();
        }
    }
}
