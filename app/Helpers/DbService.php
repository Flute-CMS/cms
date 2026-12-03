<?php

use Flute\Core\Database\Entities\Server;
use Flute\Core\Services\DatabaseService;

if (!function_exists('dbservice')) {
    function dbservice(): DatabaseService
    {
        static $instance = null;

        if ($instance === null) {
            $instance = app(DatabaseService::class);
        }

        return $instance;
    }
}

if (!function_exists('db_for')) {
    /**
     * The one shortcut to a ready-to-use external database, by integration key.
     * @throws \Throwable when no matching connection exists
     */
    function db_for(string $integration, int|Server|null $server = null): \Cycle\Database\DatabaseInterface
    {
        return dbservice()->open($integration, $server);
    }
}
