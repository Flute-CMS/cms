<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use Flute\Core\Cache\CacheKeys;
use Flute\Core\Database\DatabaseConnection;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use ReflectionMethod;

/**
 * After a cache reset a web request may build the schema first; it must know the installed modules, or it stores one without their entities.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
#[Group('solo')]
final class SchemaModuleDirsWebCompileTest extends IntegrationTestCase
{
    private const KEY = 'PhpunitSchemaProbe';

    private ?string $schemaDir = null;

    public function test_a_web_compile_with_an_empty_cache_reads_the_module_list_from_the_database(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        db()->delete('modules', ['key' => self::KEY])->run();
        db()
            ->insert('modules')
            ->values([
                'key' => self::KEY,
                'name' => self::KEY,
                'status' => 'active',
                'created_at' => new DateTimeImmutable(),
            ])
            ->run();
        cache()->delete(CacheKeys::modulesAllDb());

        $web = new class extends DatabaseConnection {
            protected function shouldSynchronouslyCompileSchema(): bool
            {
                return false;
            }
        };
        $keys = new ReflectionMethod(DatabaseConnection::class, 'getInstalledModuleKeys');

        self::assertSame([], $keys->invoke($web, false), 'a per-request load never asks the database');
        self::assertContains(self::KEY, $keys->invoke($web, true));
    }

    public function test_the_first_web_request_after_a_cache_reset_stores_a_schema_with_module_entities(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $this->installProbe();
        // An empty schema directory of its own: the cache reset, without touching the suite's schema.
        $this->schemaDir = BASE_PATH . 'storage/app/orm-test-probe-' . bin2hex(random_bytes(4));
        putenv('ORM_SCHEMA_DIRECTORY=' . $this->schemaDir);

        $web = new class extends DatabaseConnection {
            protected function shouldSynchronouslyCompileSchema(): bool
            {
                return false;
            }
        };

        self::assertTrue(
            $web->getOrm()->getSchema()->defines('phpunitSchemaProbeRecord'),
            'the request misses the module',
        );
        $stored = include DatabaseConnection::schemaFile();
        self::assertIsArray($stored, 'the first request stored no schema');
        self::assertArrayHasKey('phpunitSchemaProbeRecord', $stored, 'the stored schema lacks the module entity');
        self::assertArrayHasKey('user', $stored);
    }

    protected function tearDown(): void
    {
        db()->delete('modules', ['key' => self::KEY])->run();
        cache()->delete(CacheKeys::modulesAllDb());
        self::removeTree(BASE_PATH . 'app/Modules/' . self::KEY);
        if ($this->schemaDir !== null) {
            self::removeTree($this->schemaDir);
        }

        parent::tearDown();
    }

    /** A module row with an entity directory, the module list not cached: the state after a cache reset. */
    private function installProbe(): void
    {
        $dir = BASE_PATH . 'app/Modules/' . self::KEY . '/database/Entities';
        @mkdir($dir, 0o775, true);
        file_put_contents($dir . '/PhpunitSchemaProbeRecord.php', sprintf(<<<'PHP'
            <?php

            namespace Flute\Modules\%s\database\Entities;

            use Cycle\ActiveRecord\ActiveRecord;
            use Cycle\Annotated\Annotation\Column;
            use Cycle\Annotated\Annotation\Entity;

            #[Entity(table: 'phpunit_schema_probe_records')]
            class PhpunitSchemaProbeRecord extends ActiveRecord
            {
                #[Column(type: 'primary')]
                public int $id;
            }
            PHP, self::KEY));
        db()->delete('modules', ['key' => self::KEY])->run();
        db()
            ->insert('modules')
            ->values([
                'key' => self::KEY,
                'name' => self::KEY,
                'status' => 'active',
                'created_at' => new DateTimeImmutable(),
            ])
            ->run();
        cache()->delete(CacheKeys::modulesAllDb());
    }

    private static function removeTree(string $path): void
    {
        if (is_file($path)) {
            unlink($path);

            return;
        }
        foreach (glob($path . '/*') ?: [] as $child) {
            self::removeTree($child);
        }
        if (is_dir($path)) {
            rmdir($path);
        }
    }
}
