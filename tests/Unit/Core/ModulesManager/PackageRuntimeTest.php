<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\ModulesManager;

use Flute\Core\ModulesManager\Actions\ModuleActivate;
use Flute\Core\ModulesManager\Actions\ModuleInstall;
use Flute\Core\ModulesManager\Exceptions\IonCubeUnavailableException;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Update\Package\PackageRuntime;
use Flute\Tests\Support\FluteTestCase;

final class PackageRuntimeTest extends FluteTestCase
{
    public function test_missing_loader_refuses_encrypted_modules(): void
    {
        $this->expectException(IonCubeUnavailableException::class);
        $this->expectExceptionMessage('ionCube Loader');
        ( new PackageRuntime('8.4', 'nts', false, false) )->assertIonCube();
    }

    public function test_worker_refuses_an_encrypted_module_even_with_loader(): void
    {
        $this->expectException(IonCubeUnavailableException::class);
        $this->expectExceptionMessage('PHP-FPM');
        ( new PackageRuntime('8.4', 'ts', true, true) )->assertIonCube();
    }

    public function test_fpm_loader_is_accepted_and_the_queue_preserves_the_site_runtime(): void
    {
        $runtime = new PackageRuntime('8.3', 'nts', true, false);
        self::assertEquals($runtime, PackageRuntime::fromQueue($runtime->forQueue()));
        PackageRuntime::fromQueue($runtime->forQueue())->assertIonCube();
    }

    public function test_install_and_activation_refuse_before_touching_the_database(): void
    {
        if (PackageRuntime::loaderLoaded()) {
            self::markTestSkipped('Requires the loader to be absent');
        }

        $module = new ModuleInformation('{"name":"TestModule","dependencies":{"flute":"^2.0"}}', 'TestModule');
        $module->requiresIonCube = true;
        $manager = $this->createMock(ModuleManager::class);
        $manager->method('getModule')->with('TestModule')->willReturn($module);
        $actions = [
            new class extends ModuleInstall {
                public function call(ModuleInformation $module, ModuleManager $manager): void
                {
                    $this->runInstall($module, $manager);
                }
            },
            new class extends ModuleActivate {
                public function call(ModuleInformation $module, ModuleManager $manager): void
                {
                    $this->runActivate($module, $manager);
                }
            },
        ];
        foreach ($actions as $action) {
            try {
                $action->call($module, $manager);
                self::fail('Expected the runtime requirement to stop the lifecycle');
            } catch (IonCubeUnavailableException $e) {
                self::assertSame('admin-marketplace.ioncube.item_text', $e->messageKey());
                self::assertSame('https://docs.flute-cms.com/ru/start/requirements#ioncube', $e::DOCS_URL);
            }
        }
    }

    public function test_installed_package_keeps_the_encryption_requirement(): void
    {
        $dir = sys_get_temp_dir() . '/flute-package-' . bin2hex(random_bytes(6));
        mkdir($dir);
        $manifest = $dir . '/module.json';
        $marker = $dir . '/' . PackageRuntime::IONCUBE_MARKER;

        try {
            file_put_contents($manifest, '{"name":"TestModule"}');
            self::assertFalse(ModuleInformation::fromPath($manifest, 'TestModule')->requiresIonCube);
            file_put_contents($marker, '1');
            $module = ModuleInformation::fromPath($manifest, 'TestModule');
            self::assertTrue($module->requiresIonCube);

            if (!PackageRuntime::loaderLoaded()) {
                $this->expectException(IonCubeUnavailableException::class);
                $module->assertRuntime();
            }
        } finally {
            unlink($marker);
            unlink($manifest);
            rmdir($dir);
        }
    }
}
