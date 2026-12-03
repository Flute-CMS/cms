<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Concerns;

use Cycle\Database\Config\DatabaseConfig;
use Cycle\Database\DatabaseManager;
use Cycle\Migrations\Capsule;
use Cycle\Migrations\Config\MigrationConfig;
use Cycle\Migrations\Exception\MigrationException;
use Cycle\Migrations\FileRepository;
use Cycle\Migrations\MigrationInterface;
use Cycle\Migrations\Migrator;
use Cycle\Migrations\State;
use Flute\Core\Cache\CacheKeys;
use Flute\Core\Database\CoreMigrations;
use Flute\Core\Database\MigrationDown;

trait HandlesMigrations
{
    private static bool $migrationsLocked = false;

    /**
     * Names of migration files on disk not yet applied (PENDING); compares only the migrations table, never schema drift.
     * @return array<int,string> pending migration names
     */
    public function getPendingMigrations(?string $directory = null): array
    {
        $this->setupMigrations($directory);

        $pending = [];
        foreach ($this->migrator->getMigrations() as $migration) {
            if ($migration->getState()->getStatus() === State::STATUS_PENDING) {
                $pending[] = $migration->getState()->getName();
            }
        }

        return $pending;
    }

    /**
     * Name + executed flag for every migration in the directory, in run order.
     *
     * @return array<int,array{name:string,executed:bool}>
     */
    public function getMigrationsStatus(?string $directory = null): array
    {
        $this->setupMigrations($directory);

        $status = [];
        foreach ($this->migrator->getMigrations() as $migration) {
            $state = $migration->getState();
            $status[] = [
                'name' => $state->getName(),
                'executed' => $state->getStatus() === State::STATUS_EXECUTED,
            ];
        }

        return $status;
    }

    /**
     * Roll back executed migrations from the given directory, newest first.
     *
     * The repository must be scoped to the caller's directory: the global one would roll back the whole site's history.
     *
     * @param int|null $steps how many migrations to roll back; null = all in the directory
     * @return array<int,string> rolled back migration names
     */
    public function rollbackMigrations(string $directory, ?int $steps = null): array
    {
        $this->setupMigrations($directory);

        $rolledBack = [];

        try {
            while ($steps === null || count($rolledBack) < $steps) {
                $migration = $this->migrator->rollback();

                if ($migration === null) {
                    break;
                }

                $rolledBack[] = $migration->getState()->getName();
            }
        } finally {
            $this->forgetPendingMigrations();
        }

        return $rolledBack;
    }

    /**
     * On failure the migrations this call applied are undone through down(), newest first: MySQL commits each DDL
     * statement, so the transaction around up() rolls nothing back.
     *
     * @param int|null $limit at most this many; null = every pending one
     * @throws MigrationException
     * @return array<int,string> applied migration names
     */
    public function runMigrations(?string $directory = null, ?int $limit = null): array
    {
        // A second runner (CLI migrate during a web update) waits, then finds nothing pending instead of failing on "already exists".
        $lock = self::$migrationsLocked ? false : @fopen(storage_path('app/migrations.lock'), 'c');
        if ($lock !== false) {
            flock($lock, LOCK_EX);
            self::$migrationsLocked = true;
        }

        $applied = [];

        try {
            $this->setupMigrations($directory);

            while (
                ( $limit === null || count($applied) < $limit )
                && ( $migration = $this->migrator->run() ) !== null
            ) {
                $applied[] = $migration;
            }
        } catch (\Throwable $e) {
            $this->undoApplied(array_reverse($applied));

            throw $e;
        } finally {
            $this->forgetPendingMigrations();
            if ($lock !== false) {
                self::$migrationsLocked = false;
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }

        return array_map(static fn(MigrationInterface $m): string => $m->getState()->getName(), $applied);
    }

    /**
     * @param list<string> $names migration names in the order they were applied
     * @return list<string> rolled back migration names
     */
    public function rollbackMigrationsNamed(string $directory, array $names): array
    {
        $this->setupMigrations($directory);

        $executed = [];
        foreach ($this->migrator->getMigrations() as $migration) {
            if ($migration->getState()->getStatus() === State::STATUS_EXECUTED) {
                $executed[$migration->getState()->getName()] = $migration;
            }
        }

        $targets = [];
        foreach (array_reverse(array_values(array_unique($names))) as $name) {
            if (isset($executed[$name])) {
                $targets[] = $executed[$name];
            }
        }

        try {
            return $this->undoApplied($targets);
        } finally {
            $this->forgetPendingMigrations();
        }
    }

    /**
     * @param list<MigrationInterface> $migrations
     * @return list<string> undone migration names
     */
    private function undoApplied(array $migrations): array
    {
        $undone = [];
        foreach ($migrations as $migration) {
            $name = $migration->getState()->getName();
            $file = ( new \ReflectionClass($migration) )->getFileName();

            // An empty down() undoes nothing: the migration stays recorded, so a retry does not run it twice.
            if (is_string($file) && MigrationDown::body($file) === '') {
                continue;
            }

            try {
                $database = $this->getMigrationDbal()->database($migration->getDatabase());
                $capsule = new Capsule($database);
                $database->transaction(static fn() => $migration->withCapsule($capsule)->down());

                $row =
                    $database
                        ->select('id')
                        ->from('migrations')
                        ->where('migration', $name)
                        ->orderBy('id', 'DESC')
                        ->limit(1)
                        ->fetchAll()[0]['id'] ?? null;
                if ($row !== null) {
                    $database->delete('migrations', ['id' => $row])->run();
                }
                $undone[] = $name;
            } catch (\Throwable $undo) {
                logs()->error('Could not undo migration ' . $name . ': ' . $undo->getMessage());
            }
        }

        return $undone;
    }

    /**
     * Stamps pending migrations as executed without running them: fresh installs already have their schema from the entity baseline.
     *
     * @param array<int,string> $exceptNames pending migrations whose name contains
     *        one of these substrings are left pending (guarded/idempotent
     *        migrations that MUST actually run, e.g. infra tables with no entity)
     * @return array<int,string> stamped migration names
     */
    public function markMigrationsExecuted(?string $directory = null, array $exceptNames = []): array
    {
        $this->setupMigrations($directory);

        $stamped = [];

        foreach ($this->migrator->getMigrations() as $migration) {
            if ($migration->getState()->getStatus() !== State::STATUS_PENDING) {
                continue;
            }

            $name = $migration->getState()->getName();

            foreach ($exceptNames as $exception) {
                if ($exception !== '' && str_contains($name, $exception)) {
                    continue 2;
                }
            }

            $database = $this->getMigrationDbal()->database($migration->getDatabase());

            // The migrator matches rows by the file's wall-clock time in the driver's timezone; a shifted instant never matches.
            $created = \DateTimeImmutable::createFromFormat(
                'Y-m-d H:i:s',
                $migration->getState()->getTimeCreated()->format('Y-m-d H:i:s'),
                $database->getDriver()->getTimezone(),
            );

            $database
                ->insert('migrations')
                ->values([
                    'migration' => $name,
                    'time_executed' => new \DateTimeImmutable('now'),
                    'created_at' => $created,
                ])
                ->run();

            $stamped[] = $name;
        }

        $this->forgetPendingMigrations();

        return $stamped;
    }

    private function forgetPendingMigrations(): void
    {
        try {
            cache()->delete(CacheKeys::pendingMigrations());
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause — cache down: the guard re-checks once its TTL expires.
        }
    }

    protected function setupMigrations(?string $directory = null): void
    {
        $directory = $this->normalizeMigrationsDirectory($directory, CoreMigrations::DIR);
        $companion = CoreMigrations::companionOf($directory);
        $config = new MigrationConfig([
            'directory' => $directory,
            'vendorDirectories' => $companion === null ? [] : [$companion],
            'table' => 'migrations',
            'safe' => true,
        ]);

        $fileRepository = new FileRepository($config);
        $this->migrator = new Migrator($config, $this->getMigrationDbal(), $fileRepository);
        $this->migrator->configure();
    }

    private function normalizeMigrationsDirectory(?string $directory, string $default): string
    {
        if ($directory === null || trim($directory) === '') {
            return path($default);
        }

        // Module actions pass repo-relative paths (app/Modules/X/database/migrations).
        if (!str_starts_with($directory, '/') && !preg_match('/^[A-Za-z]:[\\\\\\/]/', $directory)) {
            return path($directory);
        }

        return $directory;
    }

    private function getMigrationDbal(): DatabaseManager
    {
        if ($this->migrationDbal) {
            return $this->migrationDbal;
        }

        $config = config('database');
        if (!is_array($config)) {
            $this->migrationDbal = $this->dbal ?? $this->databaseManager->getDbal();

            return $this->migrationDbal;
        }

        $defaultDb = $config['default'] ?? 'default';
        $databases = $config['databases'] ?? [];
        $connections = $config['connections'] ?? $config['drivers'] ?? [];

        $defaultDatabaseConfig = $databases[$defaultDb] ?? null;
        if (!is_array($defaultDatabaseConfig)) {
            $this->migrationDbal = $this->dbal ?? $this->databaseManager->getDbal();

            return $this->migrationDbal;
        }

        $defaultConnectionName =
            $defaultDatabaseConfig['connection'] ?? $defaultDatabaseConfig['write'] ?? $defaultDatabaseConfig['driver']
                ?? $defaultDb;

        $filteredConnections = [];
        if (is_string($defaultConnectionName) && isset($connections[$defaultConnectionName])) {
            $filteredConnections[$defaultConnectionName] = $connections[$defaultConnectionName];
        }

        $filteredConfig = [
            'default' => $defaultDb,
            'aliases' => $config['aliases'] ?? [],
            'databases' => [$defaultDb => $defaultDatabaseConfig],
            'connections' => $filteredConnections,
        ];

        $this->migrationDbal = new DatabaseManager(new DatabaseConfig($filteredConfig));

        return $this->migrationDbal;
    }
}
