<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Installer\Services;

use Flute\Core\Database\DatabaseCapabilities;
use Flute\Core\Support\FluteRequest;
use PDO;
use PDOException;

/**
 * Checks a database without writing to it: the wizard asks after every edit.
 */
final class DatabaseProbe
{
    public const PORTS = ['mysql' => '3306', 'pgsql' => '5432'];

    private const TIMEOUT = 5;

    /**
     * @return array{driver: string, host: string, port: string, database: string, username: string, password: string, prefix: string}
     */
    public static function fromRequest(FluteRequest $request): array
    {
        $driver = (string) $request->input('driver', 'mysql');
        $driver = isset(self::PORTS[$driver]) ? $driver : 'mysql';
        $port = trim((string) $request->input('port', ''));

        return [
            'driver' => $driver,
            'host' => trim((string) $request->input('host', 'localhost')) ?: 'localhost',
            'port' => $port !== '' ? $port : self::PORTS[$driver],
            'database' => trim((string) $request->input('database', '')),
            'username' => trim((string) $request->input('username', '')),
            'password' => (string) $request->input('password', ''),
            'prefix' => 'flute_',
        ];
    }

    /**
     * What a container stack hands the site in DB_* variables, as the form's starting values. The password stays out:
     * the wizard page is public until the install ends.
     *
     * @return array{driver: string, host: string, port: string, database: string, username: string}|null
     */
    public static function fromEnvironment(): ?array
    {
        $host = (string) getenv('DB_HOST');

        if ($host === '') {
            return null;
        }

        return [
            'driver' => 'mysql',
            'host' => $host,
            'port' => (string) ( getenv('DB_PORT') ?: self::PORTS['mysql'] ),
            'database' => (string) getenv('DB_DATABASE'),
            'username' => (string) getenv('DB_USERNAME'),
        ];
    }

    /** @return list<string> drivers this PHP can talk to */
    public static function drivers(): array
    {
        return array_values(array_filter(
            array_keys(self::PORTS),
            static fn(string $driver): bool => extension_loaded('pdo_' . $driver),
        ));
    }

    /**
     * @param array{driver: string, host: string, port: string, database: string, username: string, password: string, prefix: string} $db
     * @return array<string, string> field => translation key of what is wrong with it
     */
    public function validate(array $db): array
    {
        $errors = [];

        if (preg_match('/^[a-zA-Z0-9_]+$/', $db['database']) !== 1) {
            $errors['database'] = $db['database'] === '' ? 'install.db.err.name_empty' : 'install.db.err.name';
        }

        if ($db['username'] === '') {
            $errors['username'] = 'install.db.err.user_empty';
        }

        if (preg_match('/^[a-zA-Z0-9._\-]+$/', $db['host']) !== 1) {
            $errors['host'] = 'install.db.err.host';
        }

        if (!ctype_digit($db['port'])) {
            $errors['port'] = 'install.db.err.port';
        }

        return $errors;
    }

    /**
     * @param array{driver: string, host: string, port: string, database: string, username: string, password: string, prefix: string} $db
     * @param bool $ours the wizard itself has already written to this database (an interrupted run)
     * @return array{ok: bool, message: string, missing?: bool}
     */
    public function probe(array $db, bool $ours = false): array
    {
        if (!extension_loaded('pdo_' . $db['driver'])) {
            return self::no(__('install.db.err.driver', ['driver' => 'pdo_' . $db['driver']]));
        }

        try {
            $pdo = $this->open($db, $db['database']);
        } catch (PDOException $e) {
            return $this->withoutDatabase($db, $e);
        }

        $capabilities = DatabaseCapabilities::fromPdo($pdo, $db['driver']);

        if (!$capabilities->meetsMinimumVersion()) {
            return self::no($this->tooOld($capabilities));
        }

        $server = $capabilities->getServerLabel() . ' ' . $capabilities->getCleanVersion();
        $tables = $this->tables($pdo, $db);

        if (
            !$ours
            && in_array($db['prefix'] . 'users', $tables, true)
            && $this->hasRows($pdo, $db['prefix'] . 'users')
        ) {
            return self::no(__('install.db.err.taken'));
        }

        return [
            'ok' => true,
            'message' => __($tables === [] ? 'install.db.ok.empty' : 'install.db.ok.used', [
                'server' => $server,
                'count' => count($tables),
            ]),
        ];
    }

    /**
     * @param array{driver: string, host: string, port: string, database: string, username: string, password: string, prefix: string} $db
     */
    public function open(array $db, ?string $database): PDO
    {
        $dsn = "{$db['driver']}:host={$db['host']};port={$db['port']};";

        if ($database !== null) {
            $dsn .= "dbname={$database}";
        }

        return new PDO($dsn, $db['username'], $db['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => self::TIMEOUT,
        ]);
    }

    /** The server-level database a login lands in when the site's own one is not there yet. */
    public static function lobby(string $driver): ?string
    {
        return $driver === 'pgsql' ? 'postgres' : null;
    }

    /**
     * @param array{driver: string, host: string, port: string, database: string, username: string, password: string, prefix: string} $db
     * @return array{ok: bool, message: string, missing?: bool}
     */
    private function withoutDatabase(array $db, PDOException $first): array
    {
        try {
            $pdo = $this->open($db, self::lobby($db['driver']));
        } catch (PDOException $e) {
            logs('installer')->info('Installer database probe refused: ' . $e->getMessage());

            return self::no($this->explain($e));
        }

        $capabilities = DatabaseCapabilities::fromPdo($pdo, $db['driver']);

        if (!$capabilities->meetsMinimumVersion()) {
            return self::no($this->tooOld($capabilities));
        }

        if (!$this->isMissing($first)) {
            return self::no(__('install.db.err.no_access', ['database' => $db['database']]));
        }

        return [
            'ok' => true,
            'missing' => true,
            'message' => __('install.db.ok.missing', [
                'server' => $capabilities->getServerLabel() . ' ' . $capabilities->getCleanVersion(),
                'database' => $db['database'],
            ]),
        ];
    }

    private function isMissing(PDOException $e): bool
    {
        $code = (int) ( $e->errorInfo[1] ?? 0 );

        return $code === 1049 || (string) $e->getCode() === '3D000' || str_contains($e->getMessage(), 'does not exist');
    }

    private function explain(PDOException $e): string
    {
        $code = (int) ( $e->errorInfo[1] ?? $e->getCode() );
        $state = (string) ( $e->errorInfo[0] ?? $e->getCode() );
        $text = $e->getMessage();

        // PostgreSQL files every refused connection under one state, 08006: the words tell them apart.
        return match (true) {
            $code === 1045, $state === '28P01', $state === '28000', str_contains($text, 'authentication failed') => __(
                'install.db.err.denied',
            ),
            $code === 2002, $code === 2003, $code === 2005, $state === '08006', $state === '08001' => __(
                'install.db.err.unreachable',
            ),
            default => __('install.db.err.unknown'),
        };
    }

    private function tooOld(DatabaseCapabilities $capabilities): string
    {
        return __('install.db.err.old', [
            'server' => $capabilities->getServerLabel(),
            'current' => $capabilities->getCleanVersion(),
            'required' => $capabilities->getMinimumVersion(),
        ]);
    }

    /**
     * @param array{driver: string, host: string, port: string, database: string, username: string, password: string, prefix: string} $db
     * @return list<string>
     */
    private function tables(PDO $pdo, array $db): array
    {
        $sql = $db['driver'] === 'pgsql'
            ? "SELECT table_name FROM information_schema.tables WHERE table_schema = 'public'"
            : 'SHOW TABLES';

        try {
            $rows = $pdo->query($sql);
            $names = $rows === false ? [] : array_map(strval(...), $rows->fetchAll(PDO::FETCH_COLUMN));

            // The site creates its migrations table whenever it boots with a database, a container stack before the
            // wizard included: that one is not someone else's data.
            return array_values(array_diff($names, [$db['prefix'] . 'migrations']));
        } catch (PDOException) {
            return [];
        }
    }

    private function hasRows(PDO $pdo, string $table): bool
    {
        if (preg_match('/^[a-zA-Z0-9_]+$/', $table) !== 1) {
            return false;
        }

        try {
            $rows = $pdo->query("SELECT 1 FROM {$table} LIMIT 1");

            return $rows !== false && $rows->fetchColumn() !== false;
        } catch (PDOException) {
            return false;
        }
    }

    /** @return array{ok: bool, message: string} */
    private static function no(string $message): array
    {
        return ['ok' => false, 'message' => $message];
    }
}
