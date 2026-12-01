<?php

declare(strict_types = 1);

namespace Flute\Core\Platform\Update {
    if (!function_exists(__NAMESPACE__ . '\app')) {
        function app(string $class): object
        {
            return \Flute\Tests\Unit\Core\Platform\PlatformUpdateApplierTest::service($class);
        }
    }

    if (!function_exists(__NAMESPACE__ . '\path')) {
        function path(string $path = ''): string
        {
            return $GLOBALS['platform_applier_base'] . '/' . $path;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\storage_path')) {
        function storage_path(string $path = ''): string
        {
            return $GLOBALS['platform_applier_base'] . '/storage/' . $path;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\__')) {
        function __(string $key): string
        {
            return $key;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\logs')) {
        function logs(): object
        {
            return new class() {
                public function __call(string $name, array $arguments): void
                {
                }
            };
        }
    }
}

namespace Flute\Tests\Unit\Core\Platform {
    use Flute\Admin\Packages\Modules\Services\ModuleArchiveInstaller;
    use Flute\Core\ModulesManager\ModuleActions;
    use Flute\Core\ModulesManager\ModuleInformation;
    use Flute\Core\ModulesManager\ModuleManager;
    use Flute\Core\ModulesManager\ModuleMigrator;
    use Flute\Core\Platform\Update\PlatformUpdateApplier;
    use Flute\Core\Support\FileUploader;
    use Flute\Tests\Support\FluteTestCase;
    use Psr\Log\NullLogger;
    use RuntimeException;
    use Symfony\Component\Filesystem\Filesystem;

    final class PlatformUpdateApplierTest extends FluteTestCase
    {
        /** @var array<string, object> */
        private static array $services = [];

        /** @var list<string> */
        public static array $calls = [];

        public static ?string $failUpdate = null;

        public static string $installedVersion = '1.0.0';

        private string $base;

        public static function service(string $class): object
        {
            return self::$services[$class] ?? throw new RuntimeException('Unexpected app lookup ' . $class);
        }

        protected function setUp(): void
        {
            $this->base = sys_get_temp_dir() . '/flute-applier-' . bin2hex(random_bytes(6));
            $GLOBALS['platform_applier_base'] = $this->base;
            self::$calls = [];
            self::$failUpdate = null;
            self::$installedVersion = '1.0.0';

            $live = $this->base . '/app/Modules/Example';
            mkdir($live . '/Resources/config', 0o755, true);
            mkdir($live . '/Controllers', 0o755, true);
            file_put_contents($live . '/module.json', '{"name":"Example","version":"1.0.0"}');
            file_put_contents($live . '/Resources/config/settings.php', "<?php return ['a' => 1];");
            file_put_contents($live . '/Controllers/OldController.php', '<?php');

            $base = $this->base;
            self::$services = [
                FileUploader::class => new FileUploader(new Filesystem(), new NullLogger()),
                ModuleArchiveInstaller::class => new ModuleArchiveInstaller(),
                ModuleMigrator::class => new class($base) {
                    public function __construct(
                        private string $base,
                    ) {
                    }

                    public function apply(string $key): array
                    {
                        PlatformUpdateApplierTest::$calls[] = 'migrate';

                        return ['0_default_create_example_three'];
                    }

                    public function rollbackApplied(string $key, array $applied): array
                    {
                        $onDisk = (string) @file_get_contents($this->base . '/app/Modules/' . $key . '/module.json');
                        PlatformUpdateApplierTest::$calls[] = 'rollback ' . implode(',', $applied) . ' with ' . $onDisk;

                        return $applied;
                    }
                },
                ModuleManager::class => new class() {
                    public function refreshModules(): void
                    {
                    }

                    public function clearCache(): void
                    {
                    }

                    public function issetModule(string $key): bool
                    {
                        return true;
                    }

                    public function getModule(string $key): ModuleInformation
                    {
                        $module = new ModuleInformation('{"name":"Example","version":"1.2.0"}', $key);
                        $module->installedVersion = PlatformUpdateApplierTest::$installedVersion;

                        return $module;
                    }

                    public function recordInstalledVersion(string $key, string $version): void
                    {
                        PlatformUpdateApplierTest::$installedVersion = $version;
                    }
                },
                ModuleActions::class => new class() {
                    public function updateModule(ModuleInformation $module, object $manager): bool
                    {
                        PlatformUpdateApplierTest::$installedVersion = '1.1.0';
                        if (PlatformUpdateApplierTest::$failUpdate !== null) {
                            throw new RuntimeException(PlatformUpdateApplierTest::$failUpdate);
                        }
                        PlatformUpdateApplierTest::$installedVersion = '1.2.0';

                        return true;
                    }
                },
            ];
            self::$services[PlatformUpdateApplier::class] = new PlatformUpdateApplier();
            self::$services[\Flute\Core\Support\LifecycleLock::class] =
                new \Flute\Core\Support\LifecycleLock($this->base . '/lifecycle.lock');
        }

        protected function tearDown(): void
        {
            ( new Filesystem() )->remove($this->base);
        }

        public function test_the_package_replaces_the_module_folder_including_its_config_defaults(): void
        {
            self::assertTrue($this->update());

            $live = $this->base . '/app/Modules/Example';
            self::assertStringContainsString(
                "'b' => 'new-default'",
                (string) file_get_contents($live . '/Resources/config/settings.php'),
            );
            self::assertFileDoesNotExist($live . '/Controllers/OldController.php');
            self::assertSame('1.2.0', self::$installedVersion);
        }

        public function test_only_the_newest_backups_of_a_module_are_kept(): void
        {
            foreach (['2020-01-01-000000', '2020-01-02-000000', '2020-01-03-000000'] as $date) {
                mkdir($this->base . '/storage/backup/modules/Example-' . $date, 0o755, true);
            }
            mkdir($this->base . '/storage/backup/modules/ExampleTwo-2020-01-01-000000', 0o755, true);

            self::assertTrue($this->update());

            $kept = array_map('basename', glob($this->base . '/storage/backup/modules/Example-*') ?: []);
            self::assertCount(3, $kept);
            self::assertNotContains('Example-2020-01-01-000000', $kept);
            self::assertDirectoryExists($this->base . '/storage/backup/modules/ExampleTwo-2020-01-01-000000');
        }

        public function test_a_failure_mid_update_undoes_its_migrations_and_version_before_the_files(): void
        {
            self::$failUpdate = 'update_1_2_0 failed';

            self::assertFalse($this->update());

            $live = $this->base . '/app/Modules/Example';
            self::assertSame(
                ['migrate', 'rollback 0_default_create_example_three with {"name":"Example","version":"1.2.0"}'],
                self::$calls,
            );
            self::assertSame('1.0.0', self::$installedVersion);
            self::assertSame("<?php return ['a' => 1];", file_get_contents($live . '/Resources/config/settings.php'));
            self::assertFileExists($live . '/Controllers/OldController.php');
        }

        private function update(): bool
        {
            $package = $this->base . '/package';
            mkdir($package . '/Resources/config', 0o755, true);
            file_put_contents($package . '/module.json', '{"name":"Example","version":"1.2.0"}');
            file_put_contents(
                $package . '/Resources/config/settings.php',
                "<?php return ['a' => 1, 'b' => 'new-default'];",
            );

            return ( new PlatformUpdateApplier() )->apply('module', 'Example', $package, 'update')['ok'];
        }
    }
}
