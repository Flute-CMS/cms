<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Concerns;

use Cycle\Annotated;
use Cycle\Annotated\Locator\TokenizerEmbeddingLocator;
use Cycle\Annotated\Locator\TokenizerEntityLocator;
use Cycle\ORM\Entity\Behavior\EventDrivenCommandGenerator;
use Cycle\ORM\ORM;
use Cycle\Schema;
use Cycle\Schema\Compiler;
use Cycle\Schema\Registry;
use Flute\Core\Database\Support\DeclaredSchemaDatabases;
use Flute\Core\Optimize\CompiledPaths;
use Spiral\Tokenizer\ClassLocator;
use Throwable;

trait HandlesSchemaCompilation
{
    public function recompileOrmSchema(bool $cache = false): void
    {
        if ($cache && file_exists(self::schemaFile())) {
            $this->ensureDbal();

            // Non-CLI boots never recompile or overwrite the cache: under opcache FPM reflection drops entities nondeterministically.
            // A genuinely stale cache is fixed by cache:warmup (CLI), never by an FPM recompile.
            if (!$this->shouldSynchronouslyCompileSchema()) {
                $this->loadCachedSchemaIntoOrm();

                return;
            }

            if ($this->isSchemaCacheValid()) {
                $this->loadCachedSchemaIntoOrm();

                return;
            }
        }

        $lockFile = self::schemaDirectory() . 'cache' . DIRECTORY_SEPARATOR . 'orm_schema.lock';
        $lockHandle = \Flute\Core\Services\FileLockService::acquireLockWithWait($lockFile, 15.0);

        if ($lockHandle === false) {
            if (file_exists(self::schemaFile())) {
                logs()->debug('ORM schema compilation: lock held by another process, using cached schema');
                $this->ensureDbal();
                $this->loadCachedSchemaIntoOrm();

                return;
            }

            logs()->warning(
                'ORM schema compilation: lock timeout and no cached schema, waiting for compilation to finish',
            );

            $lockHandle = \Flute\Core\Services\FileLockService::acquireLockWithWait($lockFile, 60.0);

            if ($lockHandle === false) {
                logs()->error('ORM schema compilation: failed to acquire lock after extended wait');

                return;
            }

            if (file_exists(self::schemaFile())) {
                \Flute\Core\Services\FileLockService::releaseLock($lockHandle);
                $this->ensureDbal();
                $this->loadCachedSchemaIntoOrm();

                return;
            }
        }

        try {
            $this->ensureDbal();

            $validDirs = [];

            foreach ($this->entitiesDirs as $dir) {
                if (file_exists($dir) && is_dir($dir)) {
                    $validDirs[] = $dir;
                } else {
                    logs()->debug("Skipping non-existent entity directory: {$dir}");
                }
            }

            $this->entitiesDirs = $validDirs;

            $this->ensureInstalledModuleEntityDirs(compiling: true);

            $classLocator = $this->getClassLocator();

            try {
                $prevHandler = set_error_handler(static function (int $errno, string $errstr, string $errfile) use (
                    &$prevHandler,
                ) {
                    if (
                        ( $errno === E_WARNING || $errno === E_NOTICE )
                        && str_contains($errfile, 'cycle' . DIRECTORY_SEPARATOR . 'database')
                    ) {
                        return true;
                    }

                    return $prevHandler ? $prevHandler(...func_get_args()) : false;
                });

                try {
                    $schemaArray = $this->compileSchema($classLocator);
                } finally {
                    restore_error_handler();
                }
            } catch (Throwable $compileError) {
                logs('database')->error('Schema compilation failed: ' . $compileError->getMessage());

                if (is_file(self::schemaFile())) {
                    logs('database')->warning('Falling back to the current ORM schema');
                    $this->loadCachedSchemaIntoOrm();
                    \Flute\Core\Services\FileLockService::releaseLock($lockHandle);

                    return;
                }

                \Flute\Core\Services\FileLockService::releaseLock($lockHandle);

                throw $compileError;
            }

            // Regression guard: a recompile must never drop a role the trusted cache has (lost #[Entity] under opcache, or a stale sibling process).
            // Only an explicit forceRefreshSchema() may shrink the role set, e.g. on module uninstall.
            $forced = $this->schemaForceRefreshing;
            if (!( $forced && PHP_SAPI === 'cli' )) {
                if (is_file(self::schemaFile())) {
                    $cachedSchema = @include self::schemaFile();
                    $cachedRoles = is_array($cachedSchema) ? array_keys($cachedSchema) : [];
                    $missingRoles = array_diff($cachedRoles, array_keys($schemaArray));

                    if ($forced) {
                        $missingRoles = array_filter($missingRoles, static function ($role) use ($cachedSchema): bool {
                            $class = $cachedSchema[$role][\Cycle\ORM\SchemaInterface::ENTITY] ?? null;

                            try {
                                return is_string($class) && class_exists($class);
                            } catch (Throwable) {
                                return false;
                            }
                        });
                    }

                    // Lost roles come from the trusted schema; entities edited since it was written still land.
                    $kept = $missingRoles === []
                        ? []
                        : self::overlayEditedEntities(
                            $cachedSchema,
                            $schemaArray,
                            (int) @filemtime(self::schemaFile()),
                        );

                    if ($missingRoles !== [] && $kept !== $cachedSchema) {
                        logs('database')->warning(sprintf(
                            'ORM schema recompile lost %d roles (%s): kept them from the trusted schema, updated the edited entities. SAPI=%s',
                            count($missingRoles),
                            implode(',', array_slice($missingRoles, 0, 8)),
                            PHP_SAPI,
                        ));
                        $schemaArray = $kept;
                    } elseif ($missingRoles !== []) {
                        logs('database')->error(sprintf(
                            'Discarding regressed ORM schema recompile (%d roles, missing %d the trusted %d-role cache had: %s); restoring trusted schema. SAPI=%s',
                            count($schemaArray),
                            count($missingRoles),
                            count($cachedRoles),
                            implode(',', array_slice($missingRoles, 0, 8)),
                            PHP_SAPI,
                        ));

                        // Keep the trusted schema and rewrite its meta, so it validates and no refresh is re-queued per request.
                        $this->writeSchemaMeta($this->entitiesDirs, count($cachedRoles));

                        $this->loadCachedSchemaIntoOrm();
                        $this->schemaNeedsUpdate = false;

                        return;
                    }
                }
            }

            $ormSchema = new \Cycle\ORM\Schema($schemaArray);

            // Atomic swap: workers see either the old or the new file, never a truncated one.
            // A new schema must be re-verified, so the fp-cache fast path is dropped with it.
            try {
                CompiledPaths::writeAtomic(self::schemaFile(), '<?php return ' . var_export($schemaArray, true) . ';');
                self::ensureGroupWritable(self::schemaFile());
                @unlink(self::schemaFpCacheFile());
                @unlink(self::schemaStateFile());
                $this->writeSchemaMeta($this->entitiesDirs, count($schemaArray));
            } catch (Throwable $e) {
                // This process still gets the compiled schema in memory below.
                logs('database')->error('ORM schema cache write failed: ' . $e->getMessage());
            }

            $commandGenerator = new EventDrivenCommandGenerator($ormSchema, app()->getContainer());

            $this->orm = new ORM(
                factory: ( new \Cycle\ORM\Factory($this->dbal) )->withDefaultSchemaClasses([
                    \Cycle\ORM\SchemaInterface::TYPECAST_HANDLER => \Flute\Core\Database\Typecast\JsonTypecast::class,
                ]),
                schema: $ormSchema,
                commandGenerator: $commandGenerator,
                // Entities loaded before the swap stay known: with an empty heap a save would insert them again.
                heap: isset($this->orm) ? $this->orm->getHeap() : null,
            );

            $this->ormIntoContainer();

            $this->schemaNeedsUpdate = false;
        } finally {
            \Flute\Core\Services\FileLockService::releaseLock($lockHandle);
        }
    }

    /**
     * The trusted schema with the roles of $fresh whose entity file was edited after $trustedAt.
     *
     * @param array<string, array<int|string, mixed>> $trusted
     * @param array<string, array<int|string, mixed>> $fresh
     *
     * @return array<string, array<int|string, mixed>>
     *
     * @internal
     */
    public static function overlayEditedEntities(array $trusted, array $fresh, int $trustedAt): array
    {
        foreach ($fresh as $role => $entry) {
            $class = $entry[\Cycle\ORM\SchemaInterface::ENTITY] ?? null;
            try {
                $file = is_string($class) && class_exists($class)
                    ? ( new \ReflectionClass($class) )->getFileName()
                    : false;
            } catch (Throwable) {
                $file = false;
            }

            if (!isset($trusted[$role]) || $file !== false && (int) @filemtime($file) > $trustedAt) {
                $trusted[$role] = $entry;
            }
        }

        return $trusted;
    }

    /**
     * Compiles the ORM schema from entity attributes; never touches the live database (no SyncTables).
     */
    public function compileSchema(ClassLocator $classLocator): array
    {
        $embeddingLocator = new TokenizerEmbeddingLocator($classLocator);
        $entityLocator = new TokenizerEntityLocator($classLocator);

        $schemaGenerators = [
            new Schema\Generator\ResetTables(),
            new Annotated\Embeddings($embeddingLocator),
            new Annotated\Entities($entityLocator),
            new Annotated\TableInheritance(),
            new Annotated\MergeColumns(),
            new Schema\Generator\GenerateRelations(),
            new Schema\Generator\GenerateModifiers(),
            new Schema\Generator\ValidateEntities(),
            new Schema\Generator\RenderTables(),
            new Schema\Generator\RenderRelations(),
            new Schema\Generator\RenderModifiers(),
            new Schema\Generator\ForeignKeys(),
            new Annotated\MergeIndexes(),
            new \Flute\Core\Database\Support\StripOrphanRelationColumns(),
            new Schema\Generator\GenerateTypecast(),
        ];

        return $this->applySoftDeleteScopes(( new Compiler() )->compile(
            new Registry(new DeclaredSchemaDatabases($this->dbal)),
            $schemaGenerators,
        ));
    }

    /**
     * Adds the read scope (deleted_at IS NULL): Cycle's SoftDelete only rewrites deletes into updates.
     * This covers eager-loaded relations; the root query is covered by the SoftDeletes trait.
     *
     * @param array<string, array<int, mixed>> $schemaArray
     * @return array<string, array<int, mixed>>
     */
    private function applySoftDeleteScopes(array $schemaArray): array
    {
        $listenerKey = \Cycle\ORM\SchemaInterface::LISTENERS;
        $scopeKey = \Cycle\ORM\SchemaInterface::SCOPE;

        foreach ($schemaArray as $role => $definition) {
            if (!is_array($definition)) {
                continue;
            }

            // Respect an explicitly configured scope (do not override custom scopes).
            if (( $definition[$scopeKey] ?? null ) !== null) {
                continue;
            }

            $listeners = $definition[$listenerKey] ?? null;
            if (!is_array($listeners)) {
                continue;
            }

            $field = null;
            foreach ($listeners as $listener) {
                if (
                    is_array($listener)
                    && ( $listener[0] ?? null ) === \Cycle\ORM\Entity\Behavior\Listener\SoftDelete::class
                ) {
                    $field = $listener[1]['field'] ?? 'deletedAt';

                    break;
                }
            }

            if ($field === null) {
                continue;
            }

            $schemaArray[$role][$scopeKey] = new \Flute\Core\Database\Scope\SoftDeleteScope($field);
        }

        return $schemaArray;
    }

    private function ensureDbal(): void
    {
        if (isset($this->dbal)) {
            return;
        }

        $this->dbal = $this->databaseManager->getDbal();
        $timingLogger = new \Flute\Core\Database\DatabaseTimingLogger(
            logs('database'),
            (bool) config('database.debug'),
        );
        $this->dbal->setLogger($timingLogger);
    }
}
