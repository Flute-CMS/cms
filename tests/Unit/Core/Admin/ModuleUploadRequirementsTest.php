<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Modules\Services\ArchiveInstallException;
use Flute\Admin\Packages\Modules\Services\ModuleUploadInstaller;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Tests\Support\FluteTestCase;
use ReflectionClass;
use ReflectionMethod;

final class ModuleUploadRequirementsTest extends FluteTestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/Support/translator_stub.php';
    }

    public function test_a_php_constraint_with_an_operator_is_checked_not_waved_through(): void
    {
        $check = new ReflectionMethod(ModuleUploadInstaller::class, 'checkRequirements');
        $manager = ( new ReflectionClass(ModuleManager::class) )->newInstanceWithoutConstructor();

        try {
            $check->invoke(new ModuleUploadInstaller(), ['flute' => '^2.0', 'php' => '>=99.0'], $manager);
            self::fail('An unmet PHP constraint was accepted.');
        } catch (ArchiveInstallException $e) {
            self::assertSame('incompatible_version', $e->errorCode);
        }
    }

    public function test_an_archive_written_for_flute_1_is_refused_before_anything_is_checked_or_copied(): void
    {
        $check = new ReflectionMethod(ModuleUploadInstaller::class, 'checkRequirements');
        $manager = ( new ReflectionClass(ModuleManager::class) )->newInstanceWithoutConstructor();

        foreach ([[], ['flute' => '>=1.0.0'], ['flute' => '^1.5', 'php' => '>=99.0']] as $dependencies) {
            try {
                $check->invoke(new ModuleUploadInstaller(), $dependencies, $manager);
                self::fail('A Flute 1.x archive was accepted.');
            } catch (ArchiveInstallException $e) {
                self::assertSame('needs_adaptation', $e->errorCode);
            }
        }
    }
}
