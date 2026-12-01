<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Update\Support\UpdateOverview;
use Flute\Core\ModulesManager\ModuleInstallRunner;
use Flute\Tests\Support\FluteTestCase;
use ReflectionMethod;

final class UpdatePackagePollingTest extends FluteTestCase
{
    public function test_update_center_keeps_the_pending_package_visible_until_retry_is_due(): void
    {
        $record = tempnam(sys_get_temp_dir(), 'flute-update-poll-');
        self::assertIsString($record);
        ModuleInstallRunner::keepIn($record);
        try {
            $components = [
                ['type' => 'module', 'id' => 'module:sample'],
                ['type' => 'theme', 'id' => 'theme:sample'],
            ];
            self::assertTrue(ModuleInstallRunner::prepare('sample', 60, []));
            $read = new ReflectionMethod(UpdateOverview::class, 'modulePackages');
            [$status, $retryAfter] = $read->invokeArgs(new UpdateOverview(), [&$components]);

            self::assertSame('{"sample":"preparing"}', $status);
            self::assertGreaterThan(0, $retryAfter);
            self::assertSame($retryAfter, $components[0]['packageState']['retry_after']);
            self::assertArrayNotHasKey('packageState', $components[1]);
        } finally {
            ModuleInstallRunner::keepIn(null);
            unlink($record);
        }
    }
}
