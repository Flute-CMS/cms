<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Installer\Services;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\EntityMigrationGenerator;
use Flute\Core\Database\Seeders\SeederRunner;
use Flute\Core\Database\Support\TableCharset;
use PDOException;
use RuntimeException;

/**
 * One request per step: `connect` writes the config, `prepare` settles migrations, `install` builds tables.
 * Each step reads what the previous one left on disk, not what its request still holds in memory.
 */
final class SchemaInstaller
{
    /**
     * Migrations for tables no entity describes: they run for real, never stamped as executed, or a fresh site lacks the table.
     */
    private const IDEMPOTENT_INFRA_MIGRATIONS = [
        'create_queue_jobs_table',
        'create_outbox_events_table',
        'create_audit_logs_table',
        'add_mfa_passed_to_remember_tokens',
        'studio_site_layers',
    ];

    /** Applied once and never replayed, so it stays out of every directory a later migration run reads. */
    private const BASELINE_DIRECTORY = 'storage/app/baseline-migrations';

    public function __construct(
        private readonly DatabaseProbe $probe,
    ) {
    }

    /**
     * @param array{driver: string, host: string, port: string, database: string, username: string, password: string, prefix: string} $db
     */
    public function connect(array $db): void
    {
        $this->createIfMissing($db);

        $connection = ( new DatabaseConfigFactory() )->makeConnection(
            $db['driver'],
            $db['host'],
            $db['port'],
            $db['database'],
            $db['username'],
            $db['password'],
        );

        if ($connection === null) {
            throw new RuntimeException(__('install.db.err.driver', ['driver' => $db['driver']]));
        }

        $config = (array) config('database');
        $config['connections']['default'] = $connection;
        $config['databases']['default']['prefix'] = $db['prefix'];

        $this->persist($config);
        config()->set('database', $config);
    }

    /**
     * The config service cannot save `database` (its objects are not plain data), so the wizard writes the file itself.
     *
     * @param array<string, mixed> $config
     */
    private function persist(array $config): void
    {
        $file = path('config/database.php');
        $temp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';

        if (
            file_put_contents($temp, "<?php\n\nreturn " . var_export($config, true) . ";\n", LOCK_EX) === false
            || !rename($temp, $file)
        ) {
            @unlink($temp);

            throw new RuntimeException(__('install.run.err.database'));
        }

        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }

        config()->invalidateCompiledCache();
    }

    /**
     * Stamps the historical migrations as executed (the entity baseline already
     * holds their result) and runs the guarded ones for real.
     */
    public function prepare(): void
    {
        /** @var DatabaseConnection $db */
        $db = app(DatabaseConnection::class);

        TableCharset::repair($db->getDbal()->database());
        $db->markMigrationsExecuted(null, self::IDEMPOTENT_INFRA_MIGRATIONS);
        $db->runMigrations();
    }

    /**
     * Creates every entity table as one baseline migration.
     * Runs in its own request: the connection that ran `prepare` still remembers the database without these tables.
     */
    public function install(): void
    {
        /** @var DatabaseConnection $db */
        $db = app(DatabaseConnection::class);

        $directory = path(self::BASELINE_DIRECTORY);
        // A run cut off by a hosting time limit leaves its baseline, which the migrator would replay over the tables.
        foreach (glob($directory . '/*.php') ?: [] as $file) {
            @unlink($file);
        }

        // Only core tables: no module is installed in a fresh database, yet a module list or schema left in storage by
        // another one would put its tables here unrecorded, and its own migrations fail on them at install.
        ( new EntityMigrationGenerator() )->generateAndApply($db, [DatabaseConnection::ENTITIES_DIR], $directory);
    }

    /** Compiles the schema cache and seeds reference data: the tables are there by now. */
    public function seed(): void
    {
        /** @var DatabaseConnection $db */
        $db = app(DatabaseConnection::class);
        $db->recompileOrmSchema(false);

        db()->transaction(static fn() => app(SeederRunner::class)->run());
    }

    /**
     * @param array{driver: string, host: string, port: string, database: string, username: string, password: string, prefix: string} $db
     */
    private function createIfMissing(array $db): void
    {
        if ($this->opens($db)) {
            return;
        }

        $name = $db['database'];

        if (preg_match('/^[a-zA-Z0-9_]+$/', $name) !== 1) {
            throw new RuntimeException(__('install.db.err.name'));
        }

        try {
            $this->probe
                ->open($db, DatabaseProbe::lobby($db['driver']))
                ->exec(
                    $db['driver'] === 'pgsql'
                        ? 'CREATE DATABASE "' . $name . '"'
                        : "CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci",
                );
        } catch (PDOException $e) {
            logs('installer')->warning('Installer could not create the database: ' . $e->getMessage());

            throw new RuntimeException(__('install.db.err.cannot_create', ['database' => $name]), 0, $e);
        }
    }

    /**
     * @param array{driver: string, host: string, port: string, database: string, username: string, password: string, prefix: string} $db
     */
    private function opens(array $db): bool
    {
        try {
            $this->probe->open($db, $db['database']);

            return true;
        } catch (PDOException) {
            // Not there, or not ours to open: creating it settles which.
            return false;
        }
    }
}
