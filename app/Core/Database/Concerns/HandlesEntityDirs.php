<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Concerns;

use Flute\Core\Cache\CacheKeys;
use Spiral\Tokenizer\ClassLocator;
use Spiral\Tokenizer\Config\TokenizerConfig;
use Spiral\Tokenizer\Tokenizer;
use Throwable;

trait HandlesEntityDirs
{
    /** @return list<string> the entity directories of the schema: the core's, then whatever was added */
    public function entityDirs(): array
    {
        return array_values(array_unique([self::ENTITIES_DIR, ...$this->entitiesDirs]));
    }

    /** @param ?list<string> $entities what the directory holds, when the caller knows it */
    public function addDir(string $directory, ?array $entities = null): void
    {
        if ($entities === null && !is_dir($directory)) {
            logs()->debug("Directory does not exist: {$directory}");

            return;
        }

        $this->entitiesDirs[] = $directory;

        if (!isset($this->orm)) {
            return;
        }

        foreach ($entities ?? $this->getEntitiesFromDirectory($directory) as $entityClass) {
            if (!$this->isEntityInSchema($entityClass)) {
                $this->schemaNeedsUpdate = true;

                return;
            }
        }
    }

    protected function isEntityInSchema(string $entityClass): bool
    {
        $ormSchema = $this->orm->getSchema();

        return $ormSchema->defines(lcfirst($entityClass));
    }

    protected function getEntitiesFromDirectory(string $directory): array
    {
        if (!is_dir($directory)) {
            return [];
        }

        // Keyed on directory state: a file added or removed changes the mtime and so the key.
        return cache()->callback(
            'entity_dir.' . md5($directory . '|' . (int) @filemtime($directory)),
            static function () use ($directory): array {
                $finder = finder();
                $finder->files()->in($directory)->name('*.php');

                $entities = [];
                foreach ($finder as $file) {
                    $entities[] = $file->getBasename('.php');
                }

                return $entities;
            },
            86400,
        );
    }

    protected function getClassLocator(): ClassLocator
    {
        return ( new Tokenizer(new TokenizerConfig([
            'directories' => $this->entitiesDirs,
        ])) )->classLocator();
    }

    /**
     * @param bool $compiling the schema is being built now: the module list may be read from the
     *                        database when the cache has none (a per-request load must not)
     */
    private function ensureInstalledModuleEntityDirs(bool $compiling = false): void
    {
        $expectedDirs = $this->getExpectedSchemaEntityDirs($compiling);
        $this->entitiesDirs = $this->normalizeDirs(array_merge($this->entitiesDirs, $expectedDirs));
    }

    /**
     * @return array<int,string>
     */
    private function getExpectedSchemaEntityDirs(bool $compiling = false): array
    {
        $dirs = array_merge([self::ENTITIES_DIR], $this->entitiesDirs);

        $moduleKeys = $this->getInstalledModuleKeys($compiling);

        if (empty($moduleKeys)) {
            $cachedDirs = $this->getCachedSchemaDirs();
            if ($cachedDirs !== []) {
                return $this->normalizeDirs(array_merge($dirs, $cachedDirs));
            }
        }

        $dirs = array_merge($dirs, $this->moduleEntityDirs($moduleKeys, $compiling));

        return $this->normalizeDirs($dirs);
    }

    /**
     * @param array<int,string> $moduleKeys
     * @return list<string>
     */
    private function moduleEntityDirs(array $moduleKeys, bool $compiling): array
    {
        // Asked twice per request, and a stat of a missing directory is never cached by PHP.
        static $found = [];
        $memo = implode('|', $moduleKeys) . '|' . (int) @filemtime(path('app/Modules'));
        if (!$compiling && isset($found[$memo])) {
            return $found[$memo];
        }

        $key = 'schema.module_dirs.' . md5($memo);
        $kept = $compiling || is_debug() ? null : cache()->get($key);
        if (is_array($kept)) {
            return $found[$memo] = array_values($kept);
        }

        $dirs = [];
        foreach ($moduleKeys as $moduleKey) {
            $candidates = [
                path("app/Modules/{$moduleKey}/database/Entities"),
                path("app/Modules/{$moduleKey}/Database/Entities"),
            ];

            foreach ($candidates as $entitiesDir) {
                if (is_dir($entitiesDir)) {
                    $dirs[] = $entitiesDir;

                    break;
                }
            }
        }

        if (!$compiling && !is_debug()) {
            cache()->set($key, $dirs, 3600);
        }

        return $found[$memo] = $dirs;
    }

    /**
     * @return array<int,string>
     */
    private function getInstalledModuleKeys(bool $compiling = false): array
    {
        $keys = [];

        try {
            $cached = cache()->get(CacheKeys::modulesAllDb(), []);
            if (is_array($cached)) {
                foreach ($cached as $row) {
                    $key = $row['key'] ?? null;
                    $status = $row['status'] ?? null;
                    if (is_string($key) && $key !== '' && $status !== 'notinstalled') {
                        $keys[$key] = true;
                    }
                }
            }
        } catch (Throwable $e) {
            logs('database')->debug('Cached module list unavailable for schema dirs: ' . $e->getMessage());
        }

        if (!empty($keys)) {
            return array_keys($keys);
        }

        // A schema compiled without the module list has no module entities and would be served to every request.
        if (!$compiling && !$this->shouldSynchronouslyCompileSchema()) {
            return [];
        }

        try {
            if (!isset($this->dbal)) {
                $this->dbal = $this->databaseManager->getDbal();
            }

            $database = $this->dbal->database();
            $select = $database->select()->from('modules')->columns('key', 'status');
            $rows = $select->fetchAll();
            foreach ($rows as $row) {
                $key = $row['key'] ?? null;
                $status = $row['status'] ?? null;
                if (is_string($key) && $key !== '' && $status !== 'notinstalled') {
                    $keys[$key] = true;
                }
            }
        } catch (Throwable $e) {
            logs('database')->debug('Database module list unavailable for schema dirs: ' . $e->getMessage());
        }

        return array_keys($keys);
    }

    /**
     * @param array<int,string> $dirs
     * @return array<int,string>
     */
    private function normalizeDirs(array $dirs): array
    {
        // Memoized per request: the same few dozen directories are checked several times.
        static $resolved = [];
        static $for = null;
        if ($for !== ( $_SERVER['FLUTE_REQUEST_START'] ?? null )) {
            $for = $_SERVER['FLUTE_REQUEST_START'] ?? null;
            $resolved = [];
        }

        $unique = [];

        foreach ($dirs as $dir) {
            if (!is_string($dir) || $dir === '') {
                continue;
            }

            $real = $resolved[$dir] ??= is_dir($dir) ? ( realpath($dir) ?: $dir ) : '';
            if ($real !== '') {
                $unique[$real] = true;
            }
        }

        $out = array_keys($unique);
        sort($out, SORT_STRING);

        return $out;
    }

    /**
     * @param array<int,mixed> $a
     * @param array<int,mixed> $b
     */
    private function dirsEqual(array $a, array $b): bool
    {
        $na = $this->normalizeDirs(array_map(static fn($v) => is_string($v) ? $v : '', $a));
        $nb = $this->normalizeDirs(array_map(static fn($v) => is_string($v) ? $v : '', $b));

        return $na === $nb;
    }
}
