<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Installer\Services {
    if (!function_exists(__NAMESPACE__ . '\app')) {
        function app(mixed ...$args): mixed
        {
            return $GLOBALS['schema_installer_app'][$args[0] ?? ''] ?? \app(...$args);
        }
    }

    if (!function_exists(__NAMESPACE__ . '\path')) {
        function path(string $relative = ''): string
        {
            return isset($GLOBALS['schema_installer_base'])
                ? $GLOBALS['schema_installer_base'] . $relative
                : \path($relative);
        }
    }
}

namespace Flute\Tests\Unit\CoreModules\Installer {
    use Flute\Core\Database\DatabaseConnection;
    use Flute\Core\Database\Seeders\SeederRunner;
    use Flute\Core\Modules\Installer\Services\DatabaseProbe;
    use Flute\Core\Modules\Installer\Services\SchemaInstaller;
    use Flute\Tests\Support\FluteTestCase;

    final class SchemaInstallerBaselineTest extends FluteTestCase
    {
        protected function tearDown(): void
        {
            unset($GLOBALS['schema_installer_app'], $GLOBALS['schema_installer_base']);
        }

        public function test_the_baseline_of_a_fresh_database_builds_only_core_tables(): void
        {
            $db = new class() extends DatabaseConnection {
                /** @var list<array<int,string>|null> */
                public array $scopes = [];

                public function __construct()
                {
                }

                public function generateMigrationDiff(
                    ?string $directory = null,
                    ?string $namePrefix = null,
                    ?array $entityDirs = null,
                    ?array $scopeDirs = null,
                ): array {
                    $this->scopes[] = $scopeDirs;

                    return [];
                }

                public function recompileOrmSchema(bool $cache = false): void
                {
                }
            };

            $GLOBALS['schema_installer_base'] =
                sys_get_temp_dir() . '/flute-baseline-' . bin2hex(random_bytes(4)) . '/';
            $GLOBALS['schema_installer_app'] = [
                DatabaseConnection::class => $db,
                SeederRunner::class => new class() {
                    public function run(): void
                    {
                    }
                },
            ];

            ( new SchemaInstaller(new DatabaseProbe()) )->install();

            self::assertSame([[DatabaseConnection::ENTITIES_DIR]], $db->scopes);
        }
    }
}
