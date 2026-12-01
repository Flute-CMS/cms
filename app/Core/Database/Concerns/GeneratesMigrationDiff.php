<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Concerns;

use Cycle\Annotated;
use Cycle\Annotated\Locator\TokenizerEmbeddingLocator;
use Cycle\Annotated\Locator\TokenizerEntityLocator;
use Cycle\Migrations\Config\MigrationConfig;
use Cycle\Migrations\FileRepository;
use Cycle\Schema;
use Cycle\Schema\Compiler;
use Cycle\Schema\Generator\Migrations\GenerateMigrations;
use Cycle\Schema\Registry;
use Flute\Core\Database\CoreMigrations;

trait GeneratesMigrationDiff
{
    /**
     * Diffs the desired ORM schema against the live database and writes up()/down() migration files.
     *
     * Never runs SyncTables: pending changes must stay for GenerateMigrations (run last) to atomize.
     *
     * $entityDirs restricts the diff to exactly those directories (tests, single-entity generation).
     *
     * $scopeDirs limits operations to the tables of those directories; core drift is logged, never written, so modules never receive it.
     *
     * @param array<int,string>|null $entityDirs override the entity directories
     * @param array<int,string>|null $scopeDirs restrict the diff to these entity dirs' tables
     * @return array<int,string> registered migration filenames ([] = no changes)
     */
    public function generateMigrationDiff(
        ?string $directory = null,
        ?string $namePrefix = null,
        ?array $entityDirs = null,
        ?array $scopeDirs = null,
    ): array {
        $this->ensureDbal();

        if ($entityDirs !== null) {
            $this->entitiesDirs = array_values(array_filter($entityDirs, 'is_dir'));
        } else {
            // Mirror compileSchema(): only keep real entity dirs and pull in installed modules.
            $validDirs = [];
            foreach ($this->entitiesDirs as $dir) {
                if (is_dir($dir)) {
                    $validDirs[] = $dir;
                }
            }
            $this->entitiesDirs = $validDirs;
            $this->ensureInstalledModuleEntityDirs();
        }

        $classLocator = $this->getClassLocator();
        $embeddingLocator = new TokenizerEmbeddingLocator($classLocator);
        $entityLocator = new TokenizerEntityLocator($classLocator);

        $targetDir = $this->normalizeMigrationsDirectory($directory, CoreMigrations::SITE_DIR);
        $companion = CoreMigrations::companionOf($targetDir);
        $config = new MigrationConfig([
            'directory' => $targetDir,
            'vendorDirectories' => $companion === null ? [] : [$companion],
            'namespace' => 'Migration',
            'table' => 'migrations',
            'safe' => true,
        ]);

        // The site's migrations dir is not created on a fresh install.
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0o775, true);
        }

        $repository = new FileRepository($config);

        $before = $this->collectMigrationFiles($targetDir);

        // compileSchema()'s generators minus SyncTables (it would apply DDL and clear the diff) and GenerateTypecast.
        // GenerateMigrations must stay last: it consumes the pending diff.
        $generators = [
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
            ...( $scopeDirs === null ? [] : [new \Flute\Core\Database\Support\ScopeMigrationTables($scopeDirs)] ),
            new \Flute\Core\Database\Support\KeepStoredJson(),
            new GenerateMigrations($repository, $config),
        ];

        ( new Compiler() )->compile(new Registry($this->dbal), $generators);

        $after = $this->collectMigrationFiles($targetDir);

        return array_values(array_diff($after, $before));
    }

    /**
     * @return array<int,string>
     */
    private function collectMigrationFiles(string $directory): array
    {
        if (!is_dir($directory)) {
            return [];
        }

        $files = glob(rtrim($directory, '/') . '/*.php') ?: [];
        sort($files, SORT_STRING);

        return $files;
    }
}
