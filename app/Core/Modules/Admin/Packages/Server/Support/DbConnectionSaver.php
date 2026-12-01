<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Admin\UI\Settings\SettingsPersister;
use Flute\Core\Database\Entities\DatabaseConnection;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Services\DatabaseService;

/**
 * Validates and persists a server DB connection; driver, host, user and password live in the entity additional JSON.
 */
final class DbConnectionSaver
{
    /** Supported SQL drivers for a server DB connection. */
    public const DRIVERS = ['mysql', 'pgsql'];

    /**
     * @param array<string, mixed> $input
     * @return array<string, string> field => error message (empty when persisted)
     */
    public function save(DatabaseConnection $connection, Server $server, array $input): array
    {
        $errors = $this->validate($input);

        if ($errors !== []) {
            return $errors;
        }

        $password = (string) ( $input['password'] ?? '' );
        $clear = $input['password' . SettingsPersister::CLEAR_SUFFIX] ?? null;
        if ($password === '' && !( is_scalar($clear) && filter_var($clear, FILTER_VALIDATE_BOOLEAN) )) {
            $password = DbConnectionProbe::reusablePassword(isset($connection->id) ? $connection : null, $input);
        }

        $connection->integration = trim((string) $input['name']);
        $connection->dbname = trim((string) $input['database']);
        $connection->server = $server;
        $connection->additional = [
            'driver' => trim((string) $input['driver']),
            'host' => trim((string) $input['host']),
            'port' => (int) $input['port'],
            'user' => trim((string) $input['user']),
            // Empty keeps the stored secret, but only for the same target: it never follows a changed host.
            'password' => $password,
        ];

        $connection->save();

        DatabaseService::flushModesCache();

        return [];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, string> field => error message
     */
    public function validate(array $input): array
    {
        $errors = [];

        $name = trim((string) ( $input['name'] ?? '' ));
        $driver = trim((string) ( $input['driver'] ?? '' ));
        $host = trim((string) ( $input['host'] ?? '' ));
        $portRaw = $input['port'] ?? '';
        $database = trim((string) ( $input['database'] ?? '' ));
        $user = trim((string) ( $input['user'] ?? '' ));

        if ($name === '') {
            $errors['name'] = __('validator.required');
        }

        if (!in_array($driver, self::DRIVERS, true)) {
            $errors['driver'] = __('admin-server.db.errors.invalid_driver');
        }

        if ($host === '') {
            $errors['host'] = __('validator.required');
        }

        $port = filter_var($portRaw, FILTER_VALIDATE_INT);
        if ($port === false || $port < 1 || $port > 65535) {
            $errors['port'] = __('admin-server.db.errors.invalid_port');
        }

        if ($database === '') {
            $errors['database'] = __('validator.required');
        }

        if ($user === '') {
            $errors['user'] = __('validator.required');
        }

        return $errors;
    }
}
