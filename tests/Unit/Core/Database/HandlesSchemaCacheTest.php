<?php

declare(strict_types = 1);

namespace {
    require_once dirname(__DIR__, 3) . '/Support/logs_stub.php';
}

namespace Flute\Tests\Unit\Core\Database {
    use Cycle\ORM\Schema;
    use Cycle\ORM\SchemaInterface;
    use Flute\Core\Database\Concerns\HandlesSchemaCache;
    use Flute\Tests\Support\FluteTestCase;
    use ReflectionMethod;

    /**
     * File-based half of HandlesSchemaCache, run through a host that pins SCHEMA_FILE to a temp file.
     */
    final class HandlesSchemaCacheTest extends FluteTestCase
    {
        /** @var list<string> */
        private array $cleanup = [];

        protected function tearDown(): void
        {
            foreach ($this->cleanup as $path) {
                if (is_file($path)) {
                    @unlink($path);
                } elseif (is_dir($path)) {
                    $this->rmtree($path);
                }
            }

            $this->cleanup = [];

            parent::tearDown();
        }

        public function test_count_entity_files_counts_only_php_files_marked_with_entity_attribute(): void
        {
            $dir = $this->makeTempDir();
            $this->writeFile($dir . '/UserEntity.php', "<?php\n#[Entity]\nclass UserEntity {}");
            $this->writeFile($dir . '/RoleEntity.php', "<?php\n#[Entity(role: 'role')]\nclass RoleEntity {}");
            $this->writeFile($dir . '/Helper.php', "<?php\nclass Helper {}");
            $this->writeFile($dir . '/note.txt', '#[Entity]');
            mkdir($dir . '/Sub');
            $this->writeFile($dir . '/Sub/PageEntity.php', "<?php\n#[Entity]\nclass PageEntity {}");

            self::assertSame(3, $this->invokeCount([$dir]));
        }

        public function test_count_entity_files_ignores_missing_and_blank_dirs(): void
        {
            $dir = $this->makeTempDir();
            $this->writeFile($dir . '/AEntity.php', "<?php\n#[Entity]\nclass AEntity {}");

            self::assertSame(1, $this->invokeCount([$dir, '', '/no/such/path/xyz']));
            self::assertSame(0, $this->invokeCount([]));
        }

        public function test_schema_is_not_corrupt_when_no_entity_files_exist(): void
        {
            $emptyDir = $this->makeTempDir();
            self::assertFalse($this->invokeCorrupt([$emptyDir], schemaRoles: 0));
        }

        public function test_schema_is_not_corrupt_when_schema_file_is_missing(): void
        {
            $dir = $this->makeTempDir();
            $this->writeFile($dir . '/AEntity.php', "<?php\n#[Entity]\nclass AEntity {}");

            self::assertFalse($this->invokeCorrupt([$dir], schemaRoles: null));
        }

        public function test_schema_is_healthy_when_role_count_meets_the_85_percent_floor(): void
        {
            $dir = $this->makeTempDir();
            for ($i = 0; $i < 10; $i++) {
                $this->writeFile($dir . "/E{$i}Entity.php", "<?php\n#[Entity]\nclass E{$i}Entity {}");
            }

            // Floor is 85% of the entity files: 8 of 10.
            self::assertFalse($this->invokeCorrupt([$dir], schemaRoles: 9));
            // Equal to the floor is healthy: the guard is strictly less-than.
            self::assertFalse($this->invokeCorrupt([$dir], schemaRoles: 8));
        }

        public function test_schema_is_corrupt_when_role_count_drops_below_the_85_percent_floor(): void
        {
            $dir = $this->makeTempDir();
            for ($i = 0; $i < 10; $i++) {
                $this->writeFile($dir . "/E{$i}Entity.php", "<?php\n#[Entity]\nclass E{$i}Entity {}");
            }

            self::assertTrue($this->invokeCorrupt([$dir], schemaRoles: 7));
            self::assertTrue($this->invokeCorrupt([$dir], schemaRoles: 0));
        }

        /**
         * @param list<string> $dirs
         */
        private function invokeCount(array $dirs): int
        {
            $host = new SchemaCacheHost();
            $m = new ReflectionMethod($host, 'countEntityFiles');
            $m->setAccessible(true);

            return $m->invoke($host, $dirs);
        }

        public function test_a_restored_schema_answers_like_the_one_cycle_builds_from_the_array(): void
        {
            $built = $this->restore(['thing' => [SchemaInterface::ENTITY => \stdClass::class]]);
            $state = substr(SchemaCacheHost::SCHEMA_FILE, 0, -4) . '.state.php';

            self::assertStringContainsString('__set_state', (string) file_get_contents($state));

            $restored = $this->restore(null);

            self::assertNotSame($built, $restored);
            self::assertSame($built->toArray(), $restored->toArray());
            self::assertSame('thing', $restored->resolveAlias(\stdClass::class));
            self::assertSame(\stdClass::class, $restored->define('thing', SchemaInterface::ENTITY));
            self::assertTrue($restored->defines(\stdClass::class));
        }

        public function test_a_state_older_than_the_schema_array_is_rebuilt(): void
        {
            $this->restore(['thing' => [SchemaInterface::ENTITY => \stdClass::class]]);
            touch(substr(SchemaCacheHost::SCHEMA_FILE, 0, -4) . '.state.php', time() - 60);
            clearstatcache();

            $schema = $this->restore(['other' => [SchemaInterface::ENTITY => \stdClass::class]]);

            self::assertSame(['other'], $schema->getRoles());
            self::assertSame(['other'], $this->restore(null)->getRoles());
        }

        public function test_a_state_written_from_the_array_a_recompile_then_replaced_is_rebuilt(): void
        {
            $this->restore(['thing' => [SchemaInterface::ENTITY => \stdClass::class]]);
            $state = substr(SchemaCacheHost::SCHEMA_FILE, 0, -4) . '.state.php';

            // The recompile publishes a new file; a request that had read the old array writes its state after it.
            $next = SchemaCacheHost::SCHEMA_FILE . '.next';
            file_put_contents(
                $next,
                '<?php return '
                . var_export([
                    'thing' => [SchemaInterface::ENTITY => \stdClass::class],
                    'added' => [SchemaInterface::ENTITY => \ArrayObject::class],
                ], true)
                . ';',
            );
            rename($next, SchemaCacheHost::SCHEMA_FILE);
            touch($state, time() + 60);
            clearstatcache();
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate(SchemaCacheHost::SCHEMA_FILE, true);
            }

            self::assertSame(['thing', 'added'], $this->restore(null)->getRoles(), 'the entity added since is missing');
            self::assertSame(['thing', 'added'], $this->restore(null)->getRoles());
        }

        public function test_a_schema_with_inheritance_is_never_restored(): void
        {
            $array = [
                'thing' => [SchemaInterface::ENTITY => \stdClass::class],
                'child' => [SchemaInterface::ENTITY => \ArrayObject::class, SchemaInterface::PARENT => 'thing'],
            ];
            $this->restore($array);

            self::assertStringContainsString(
                "'schema' => false",
                (string) file_get_contents(substr(SchemaCacheHost::SCHEMA_FILE, 0, -4) . '.state.php'),
            );
            self::assertSame(['child' => []], $this->restore(null)->getInheritedRoles('thing'));
        }

        /** @param array<string, array<int, mixed>>|null $array written as the cached schema array first; null keeps the files */
        private function restore(?array $array): Schema
        {
            $state = substr(SchemaCacheHost::SCHEMA_FILE, 0, -4) . '.state.php';
            $this->cleanup[] = SchemaCacheHost::SCHEMA_FILE;
            $this->cleanup[] = $state;

            if ($array !== null) {
                file_put_contents(SchemaCacheHost::SCHEMA_FILE, '<?php return ' . var_export($array, true) . ';');

                if (function_exists('opcache_invalidate')) {
                    @opcache_invalidate(SchemaCacheHost::SCHEMA_FILE, true);
                }
            }

            $m = new ReflectionMethod(SchemaCacheHost::class, 'restoreSchema');

            return $m->invoke(null);
        }

        /**
         * @param list<string> $dirs
         * @param int|null $schemaRoles number of roles the compiled schema should
         *        report, or null to leave SCHEMA_FILE absent.
         */
        private function invokeCorrupt(array $dirs, ?int $schemaRoles): bool
        {
            // The host pins SCHEMA_FILE to a constant path, so the test writes that exact file.
            $schemaFile = SchemaCacheHost::SCHEMA_FILE;
            $this->cleanup[] = $schemaFile;

            if ($schemaRoles === null) {
                @unlink($schemaFile);
            } else {
                $roles = [];
                for ($i = 0; $i < $schemaRoles; $i++) {
                    $roles["role{$i}"] = [];
                }
                file_put_contents($schemaFile, '<?php return ' . var_export($roles, true) . ';');
            }

            $host = new SchemaCacheHost();
            $m = new ReflectionMethod($host, 'isCachedSchemaCorrupt');
            $m->setAccessible(true);

            return $m->invoke($host, $dirs);
        }

        private function makeTempDir(): string
        {
            $dir = sys_get_temp_dir() . '/flute_schema_cache_' . uniqid();
            mkdir($dir, 0o775, true);
            $this->cleanup[] = $dir;

            return $dir;
        }

        private function writeFile(string $path, string $contents): void
        {
            file_put_contents($path, $contents);
        }

        private function rmtree(string $dir): void
        {
            $items = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST,
            );

            foreach ($items as $item) {
                $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
            }

            @rmdir($dir);
        }
    }

    /**
     * Host for HandlesSchemaCache: the trait reads its schema paths from these overrides.
     */
    final class SchemaCacheHost
    {
        use HandlesSchemaCache;

        public const SCHEMA_FILE = '/tmp/flute_test_orm_schema.php';
        public const SCHEMA_META_FILE = '/tmp/flute_test_orm_schema.meta.php';

        protected static function schemaFile(): string
        {
            return self::SCHEMA_FILE;
        }

        protected static function schemaMetaFile(): string
        {
            return self::SCHEMA_META_FILE;
        }

        protected static function schemaDirectory(): string
        {
            return '/tmp/';
        }
    }
}
