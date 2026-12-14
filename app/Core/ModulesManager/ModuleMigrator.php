<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager;

use Cycle\Database\Driver\MySQL\MySQLDriver;
use Cycle\Migrations\Exception\MigrationException;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\EntityMigrationGenerator;
use Flute\Core\ModulesManager\Exceptions\ModuleUpdateNotUndoneException;

/**
 * A module's schema lifecycle. All its migrations live in one directory, so one rollback reverses everything it created.
 */
final class ModuleMigrator
{
    private DatabaseConnection $db;

    /** @var array<string,true> modules whose entity classes were loaded before their folder was replaced */
    private static array $stale = [];

    public function __construct(?DatabaseConnection $db = null)
    {
        $this->db = $db ?? app(DatabaseConnection::class);
    }

    /**
     * Applies pending shipped migrations, then a non-destructive migration for entity changes, unless the entity
     * classes in memory are older than the files ({@see carryMigrations()}); idempotent. A failure
     * undoes what this call applied before it is rethrown; a migration it could not undo (an empty or failed
     * down(), or one that failed halfway through up() on MySQL) turns the failure into
     * {@see ModuleUpdateNotUndoneException}.
     *
     * @return array<int,string> applied migration names, in the order they ran
     */
    public function apply(string $key): array
    {
        $directory = self::migrationsDirectory($key);
        $before = $this->executed($directory);

        try {
            $applied = [];
            if (is_dir(BASE_PATH . $directory)) {
                $applied = $this->db->runMigrations($directory);
            }

            // Skip the diff without entities: it compares the whole ORM schema, so core-table drift would land in this module's migrations.
            $entityDirs = EntityMigrationGenerator::moduleEntityDirs($key);
            if ($entityDirs !== [] && isset(self::$stale[$key])) {
                logs('modules')->info(
                    "Entity diff of {$key} skipped: its entity classes were loaded before the files changed",
                );
                $entityDirs = [];
            }
            self::dropCachedCode($entityDirs);
            if ($entityDirs !== []) {
                $generated = $this->executed($directory);
                try {
                    ( new EntityMigrationGenerator() )->generateAndApply($this->db, $entityDirs, $directory);
                } catch (\Throwable $e) {
                    // The caller gets no list on a throw: what this call applied is undone here, or it would stay unseen.
                    try {
                        $this->rollbackApplied($key, array_merge(
                            $applied,
                            array_values(array_diff($this->executed($directory), $generated)),
                        ));
                    } catch (\Throwable $undo) {
                        logs('modules')->error("Could not undo the migrations of {$key}: " . $undo->getMessage());
                    }

                    throw $e;
                }
                $applied = array_merge($applied, array_values(array_diff($this->executed($directory), $generated)));
            }
        } catch (\Throwable $e) {
            try {
                $kept = array_values(array_diff($this->executed($directory), $before));
            } catch (\Throwable $check) {
                logs('modules')->error("Could not check the migrations of {$key}: " . $check->getMessage());
                $kept = ['?'];
            }

            // A migration that failed inside up() is not recorded, yet on MySQL every DDL statement it ran stays.
            if ($kept === [] && $e instanceof MigrationException && $e->getPrevious() !== null && $this->ddlCommits()) {
                $kept = ['interrupted up()'];
            }

            if ($kept !== [] && !$e instanceof ModuleUpdateNotUndoneException) {
                throw new ModuleUpdateNotUndoneException(
                    "Migrations of {$key} failed and could not all be undone (" . implode(', ', $kept) . '): '
                        . $e->getMessage(),
                    0,
                    $e,
                );
            }

            throw $e;
        }

        return $applied;
    }

    /**
     * Rolls back every migration in the module's directory, newest first. Must run while the module files exist: each migration class is loaded from disk.
     *
     * @return array<int,string> rolled back migration names
     */
    public function rollback(string $key): array
    {
        $directory = self::migrationsDirectory($key);

        if (!is_dir(BASE_PATH . $directory)) {
            return [];
        }

        return $this->db->rollbackMigrations($directory);
    }

    /**
     * @param array<int,string> $applied the return value of apply()
     * @return array<int,string> rolled back migration names
     */
    public function rollbackApplied(string $key, array $applied): array
    {
        $directory = self::migrationsDirectory($key);

        if ($applied === [] || !is_dir(BASE_PATH . $directory)) {
            return [];
        }

        return $this->db->rollbackMigrationsNamed($directory, array_values($applied));
    }

    private function ddlCommits(): bool
    {
        try {
            return $this->db->getDbal()->database()->getDriver() instanceof MySQLDriver;
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * @return list<string>
     */
    private function executed(string $directory): array
    {
        if (!is_dir(BASE_PATH . $directory)) {
            return [];
        }

        $names = [];
        foreach ($this->db->getMigrationsStatus($directory) as $migration) {
            if ($migration['executed']) {
                $names[] = $migration['name'];
            }
        }

        return $names;
    }

    /**
     * A new copy of a module replaces its folder whole, but the migrations the site generated for it live there
     * too: without them an uninstall could not drop those tables. Files the new copy lacks are carried over.
     *
     * Entity classes this process already loaded keep the old columns whatever the new files say; a diff read from
     * them would undo what the new copy's migrations change, so {@see apply()} writes none for such a module.
     */
    public static function carryMigrations(string $fromModuleDir, string $toModuleDir): void
    {
        // Included files are listed by their resolved path: a site behind a symlink would never match its own folder.
        foreach ([$fromModuleDir, $toModuleDir] as $dir) {
            $entities = rtrim(str_replace('\\', '/', realpath($dir) ?: $dir), '/') . '/database/Entities/';
            foreach (get_included_files() as $file) {
                if (stripos(str_replace('\\', '/', $file), $entities) === 0) {
                    self::$stale[basename($dir)] = true;
                    break;
                }
            }
        }

        $from = $fromModuleDir . '/database/migrations';
        $to = $toModuleDir . '/database/migrations';

        foreach (glob($from . '/*.php') ?: [] as $file) {
            $target = $to . '/' . basename($file);
            if (is_file($target)) {
                continue;
            }

            if (!is_dir($to) && !@mkdir($to, 0o755, true) && !is_dir($to)) {
                throw new \RuntimeException('Cannot create ' . $to);
            }

            if (!@copy($file, $target)) {
                throw new \RuntimeException('Cannot carry migration ' . basename($file));
            }
        }
    }

    /**
     * The opcode cache may serve a replaced file for as long as its revalidation window lasts.
     *
     * @param array<int,string> $dirs
     */
    private static function dropCachedCode(array $dirs): void
    {
        if (!function_exists('opcache_invalidate')) {
            return;
        }

        foreach ($dirs as $dir) {
            foreach (glob($dir . '/*.php') ?: [] as $file) {
                @opcache_invalidate($file, true);
            }
        }
    }

    private static function migrationsDirectory(string $key): string
    {
        return sprintf('app/Modules/%s/database/migrations', $key);
    }
}
