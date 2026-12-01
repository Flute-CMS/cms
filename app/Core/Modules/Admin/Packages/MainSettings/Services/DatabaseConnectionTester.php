<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Services;

use PDO;
use PDOException;

class DatabaseConnectionTester
{
    public function testDatabaseConnection(
        string $driver,
        string $host,
        int $port,
        string $database,
        string $user,
        ?string $password,
    ): true|string {
        try {
            switch ($driver) {
                case 'mysql':
                    $dsn = "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4";
                    $options = [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_TIMEOUT => 5,
                    ];

                    break;

                case 'postgres':
                    $dsn = "pgsql:host={$host};port={$port};dbname={$database};";
                    $options = [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_TIMEOUT => 5,
                    ];

                    break;

                default:
                    return __('admin-main-settings.messages.unsupported_driver');
            }

            $pdo = new PDO($dsn, $user, $password, $options);
            $pdo = null;

            return true;
        } catch (PDOException $e) {
            return $e->getMessage();
        }
    }
}
