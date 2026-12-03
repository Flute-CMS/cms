<?php

declare(strict_types = 1);

namespace Flute\Core\Database;

/**
 * Migration-first replacement for the removed SyncTables auto-DDL: writes the entity diff as a migration and applies it.
 * A destructive diff (up() drops tables or columns) is deleted and logged, never applied.
 */
final class EntityMigrationGenerator
{
    /**
     * @param array<int,string> $extraEntityDirs additional entity directories
     *        (e.g. a module being installed that is not marked installed yet)
     * @param string|null $migrationsDir directory the generated migration is
     *        written to and applied from (null = the site's storage/migrations,
     *        applied together with the core migrations).
     *        Module install/update pass the module's own directory so the file
     *        lands where MigrationLocator / `php flute migrate` / uninstall
     *        rollback expect it, instead of polluting the global history.
     *        With extra dirs the diff is scoped to their tables only: a module
     *        install must never ALTER core tables (drift is logged instead).
     * @return array<int,string> applied migration file paths ([] = nothing to do or diff rejected)
     */
    public function generateAndApply(
        DatabaseConnection $db,
        array $extraEntityDirs = [],
        ?string $migrationsDir = null,
    ): array {
        foreach ($extraEntityDirs as $dir) {
            $db->addDir($dir);
        }

        $created = $db->generateMigrationDiff(
            $migrationsDir,
            scopeDirs: $extraEntityDirs === [] ? null : $extraEntityDirs,
        );

        if ($created === []) {
            return [];
        }

        $destructive = [];
        foreach ($created as $file) {
            $source = (string) @file_get_contents($file);

            if (self::upContainsDestructiveOps($source)) {
                $destructive[] = $file;
            }
        }

        if ($destructive !== []) {
            foreach ($created as $file) {
                @unlink($file);
            }

            logs('database')->error(
                'Auto-generated schema migration was rejected: its up() contains destructive operations '
                    . '(drop table/column). Review manually with `php flute generate:migration`: '
                    . implode(', ', array_map('basename', $destructive)),
            );

            return [];
        }

        $db->runMigrations($migrationsDir);

        return $created;
    }

    /**
     * @return array<int,string> existing entity directories of a module
     */
    public static function moduleEntityDirs(string $moduleKey): array
    {
        $candidates = [
            path("app/Modules/{$moduleKey}/database/Entities"),
            path("app/Modules/{$moduleKey}/Database/Entities"),
        ];

        return array_values(array_filter($candidates, 'is_dir'));
    }

    private static function upContainsDestructiveOps(string $source): bool
    {
        // down() legitimately drops what up() created — inspect up() only.
        $downPos = strpos($source, 'function down');
        $up = $downPos === false ? $source : substr($source, 0, $downPos);

        return (bool) preg_match('/->\s*(drop|dropColumn|dropIndex|dropForeignKey)\s*\(/', $up);
    }
}
