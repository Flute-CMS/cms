<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Concerns;

use Cycle\ORM\Entity\Behavior\EventDrivenCommandGenerator;
use Cycle\ORM\ORM;
use FilesystemIterator;
use Flute\Core\Optimize\CompiledPaths;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;

trait HandlesSchemaCache
{
    private function loadCachedSchemaIntoOrm(): void
    {
        $ormSchema = self::restoreSchema();
        $commandGenerator = new EventDrivenCommandGenerator($ormSchema, app()->getContainer());

        $this->orm = new ORM(
            factory: ( new \Cycle\ORM\Factory($this->dbal) )->withDefaultSchemaClasses([
                \Cycle\ORM\SchemaInterface::TYPECAST_HANDLER => \Flute\Core\Database\Typecast\JsonTypecast::class,
            ]),
            schema: $ormSchema,
            commandGenerator: $commandGenerator,
            heap: isset($this->orm) ? $this->orm->getHeap() : null,
        );

        $this->ormIntoContainer();
    }

    private static function schemaStateFile(): string
    {
        return substr(self::schemaFile(), 0, -4) . '.state.php';
    }

    /**
     * Restores the schema Cycle built from the array: resolving entity classes costs ~100 file reads per request.
     * The state names the array file it came from, so one built from a stale array is rebuilt.
     */
    private static function restoreSchema(): \Cycle\ORM\Schema
    {
        $state = self::schemaStateFile();
        clearstatcache(false, self::schemaFile());
        $stat = @stat(self::schemaFile());
        $stamp = $stat === false ? '' : $stat['mtime'] . ':' . $stat['size'] . ':' . $stat['ino'];

        $stored = $stat !== false && (int) @filemtime($state) >= $stat['mtime'] ? @include $state : null;
        $known = is_array($stored) && ( $stored['of'] ?? null ) === $stamp;

        if ($known && $stored['schema'] instanceof \Cycle\ORM\Schema) {
            return $stored['schema'];
        }

        // A recompile by another process (CLI, another pool) does not reach this one's opcache.
        if (!$known && function_exists('opcache_invalidate')) {
            @opcache_invalidate(self::schemaFile(), true);
        }

        $schemaArray = include self::schemaFile();
        $schema = new \Cycle\ORM\Schema($schemaArray);

        if ($known) {
            return $schema;
        }

        // The restore brings back roles and aliases, not an inheritance tree: such a schema is marked not restorable.
        $inherits = array_filter(
            $schemaArray,
            static fn(mixed $item): bool => is_array($item) && isset($item[\Cycle\ORM\SchemaInterface::PARENT]),
        );

        try {
            CompiledPaths::writeAtomic(
                $state,
                '<?php return '
                . var_export(['of' => $stamp, 'schema' => $inherits === [] ? $schema : false], true)
                . ';',
            );
            self::ensureGroupWritable($state);
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — a read-only storage keeps the slower path.
        }

        return $schema;
    }

    private function isSchemaCacheValid(): bool
    {
        if (!is_file(self::schemaMetaFile())) {
            return false;
        }

        $meta = include self::schemaMetaFile();
        if (!is_array($meta)) {
            return false;
        }

        $dirs = $meta['dirs'] ?? null;
        $expectedFingerprint = $meta['fingerprint'] ?? null;

        if (!is_array($dirs) || !is_string($expectedFingerprint) || $expectedFingerprint === '') {
            return false;
        }

        $expectedDirs = $this->getExpectedSchemaEntityDirs();
        if (!$this->dirsEqual($dirs, $expectedDirs)) {
            return false;
        }

        // Fast path (most web requests): the fp cache is written only after a full check and deleted when the schema file is rewritten.
        $cachedFpFile = self::schemaFpCacheFile();

        if (is_file($cachedFpFile)) {
            $cached = @include $cachedFpFile;
            if (
                is_array($cached)
                && ( $cached['fingerprint'] ?? '' ) === $expectedFingerprint
                && ( time() - ( $cached['time'] ?? 0 ) ) < ( $this->isDebugMode() ? 30 : 300 )
            ) {
                return true;
            }
        }

        // A recompile under FPM/opcache can drop entity classes and still look self-consistent; the entity files are the authority.
        if ($this->isCachedSchemaCorrupt($expectedDirs)) {
            return false;
        }

        try {
            $current = $this->computeEntitiesFingerprint($expectedDirs);
        } catch (Throwable) {
            return false;
        }

        $valid = hash_equals($expectedFingerprint, $current);

        if ($valid && isset($meta['entity_count'])) {
            $schemaArray = @include self::schemaFile();
            if (is_array($schemaArray)) {
                $schemaEntityCount = count($schemaArray);
                $expectedEntityCount = (int) $meta['entity_count'];

                if ($expectedEntityCount > 0 && $schemaEntityCount < ( $expectedEntityCount * 0.85 )) {
                    return false;
                }
            }
        }

        if ($valid) {
            try {
                CompiledPaths::writeAtomic(
                    $cachedFpFile,
                    '<?php return ' . var_export(['fingerprint' => $expectedFingerprint, 'time' => time()], true) . ';',
                );
                self::ensureGroupWritable($cachedFpFile);
            } catch (Throwable) {
                // @mago-expect lint:no-empty-catch-clause — fp cache is an optimisation; the next request re-verifies
            }
        }

        return $valid;
    }

    private static function schemaFpCacheFile(): string
    {
        return self::schemaDirectory() . 'cache' . DIRECTORY_SEPARATOR . 'schema_fp_cache.php';
    }

    /**
     * @param array<int,string> $dirs
     */
    private function computeEntitiesFingerprint(array $dirs): string
    {
        $parts = [];

        foreach ($dirs as $dir) {
            if ($dir === '' || !is_string($dir)) {
                continue;
            }

            $resolved = realpath($dir);
            if ($resolved === false || !is_dir($resolved)) {
                $parts[] = "missing:{$dir}";

                continue;
            }

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
                $resolved,
                FilesystemIterator::SKIP_DOTS,
            ));

            foreach ($iterator as $fileInfo) {
                if (!$fileInfo->isFile() || $fileInfo->getExtension() !== 'php') {
                    continue;
                }

                $real = $fileInfo->getRealPath();
                $parts[] =
                    ( $real !== false ? $real : $fileInfo->getPathname() )
                    . '|'
                    . $fileInfo->getMTime()
                    . '|'
                    . $fileInfo->getSize();
            }
        }

        sort($parts, SORT_STRING);

        return hash('sha256', implode("\n", $parts));
    }

    /**
     * @return array<int,string>
     */
    private function getCachedSchemaDirs(): array
    {
        if (!is_file(self::schemaMetaFile())) {
            return [];
        }

        $meta = @include self::schemaMetaFile();
        if (!is_array($meta) || !is_array($meta['dirs'] ?? null)) {
            return [];
        }

        return array_values(array_filter($meta['dirs'], static fn(mixed $dir): bool => is_string($dir) && $dir !== ''));
    }

    /**
     * @param array<int,string> $dirs
     */
    private function writeSchemaMeta(array $dirs, ?int $entityCount = null): void
    {
        $dirs = $this->normalizeDirs($dirs);

        $meta = [
            'fingerprint' => $this->computeEntitiesFingerprint($dirs),
            'dirs' => $dirs,
            'written_at' => time(),
            'entity_count' => $entityCount ?? $this->countEntityFiles($dirs),
        ];

        try {
            CompiledPaths::writeAtomic(self::schemaMetaFile(), '<?php return ' . var_export($meta, true) . ';');
            self::ensureGroupWritable(self::schemaMetaFile());
        } catch (Throwable $e) {
            logs('database')->warning('ORM schema meta write failed: ' . $e->getMessage());
        }
    }

    /**
     * Detects a schema that lost a meaningful fraction of the entity files; the files, not the schema's own meta, are authoritative.
     * @param array<int,string> $expectedDirs
     */
    private function isCachedSchemaCorrupt(array $expectedDirs): bool
    {
        $expectedEntityFiles = $this->countEntityFiles($expectedDirs);
        if ($expectedEntityFiles <= 0) {
            return false;
        }

        if (!is_file(self::schemaFile())) {
            return false;
        }

        $schemaArray = @include self::schemaFile();
        $roleCount = is_array($schemaArray) ? count($schemaArray) : 0;

        if ($roleCount < (int) floor($expectedEntityFiles * 0.85)) {
            logs('database')->error(sprintf(
                'ORM schema cache looks corrupt (%d roles vs %d entity files).',
                $roleCount,
                $expectedEntityFiles,
            ));

            return true;
        }

        return false;
    }

    private function countEntityFiles(array $dirs): int
    {
        $count = 0;
        $stringDirs = array_values(array_filter($dirs, static fn(mixed $dir): bool => is_string($dir) && $dir !== ''));

        foreach ($stringDirs as $dir) {
            $resolved = realpath($dir);
            if ($resolved === false || !is_dir($resolved)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
                $resolved,
                FilesystemIterator::SKIP_DOTS,
            ));

            foreach ($iterator as $fileInfo) {
                if (!$fileInfo->isFile() || $fileInfo->getExtension() !== 'php') {
                    continue;
                }

                $contents = @file_get_contents($fileInfo->getPathname());
                if ($contents !== false && str_contains($contents, '#[Entity')) {
                    $count++;
                }
            }
        }

        return $count;
    }

    private static function ensureGroupWritable(string $path): void
    {
        if (PHP_OS_FAMILY === 'Windows' || !is_file($path)) {
            return;
        }

        $perms = @fileperms($path);
        if ($perms !== false && ( $perms & 0o020 ) === 0) {
            @chmod($path, ( $perms | 0o060 ) & 0o7777);
        }
    }
}
