<?php

$env = static function (string $key, mixed $default = null): mixed {
    $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

    if ($value === false) {
        return $default;
    }

    if (!is_string($value)) {
        return $value;
    }

    return match (strtolower($value)) {
        'true', '(true)' => true,
        'false', '(false)' => false,
        'null', '(null)' => null,
        'empty', '(empty)' => '',
        default => $value,
    };
};

return array(
    'default' => 'default',
    'debug' => false,
    'connect_timeout' => (int) $env('DB_CONNECT_TIMEOUT', 5),
    // Boot guard for unapplied migration FILES (never schema-vs-DB drift):
    // 'off'  — no check
    // 'warn' — log a warning listing pending migrations (default)
    // 'fail' — throw on boot until the migrations are applied
    'migrations_guard' => $env('DB_MIGRATIONS_GUARD', 'warn'),
    'databases' => array(
        'default' => array(
            'connection' => 'default',
            'prefix' => 'flute_',
        ),
    ),
    'connections' => array(
        'default' => \Cycle\Database\Config\MySQLDriverConfig::__set_state(array(
            'options' => array(
                'withDatetimeMicroseconds' => false,
                'logInterpolatedQueries' => false,
                'logQueryParameters' => false,
            ),
            'defaultOptions' => array(
                'withDatetimeMicroseconds' => false,
                'logInterpolatedQueries' => false,
                'logQueryParameters' => false,
            ),
            'connection' => \Cycle\Database\Config\MySQL\TcpConnectionConfig::__set_state(array(
                'nonPrintableOptions' => array(
                    0 => 'password',
                    1 => 'PWD',
                ),
                'user' => $env('DB_USERNAME', 'flute'),
                'password' => $env('DB_PASSWORD', ''),
                'options' => array(
                    8 => 0,
                    3 => 2,
                    1002 => 'SET NAMES utf8mb4',
                    17 => false,
                    12 => false,
                    2 => 5,
                ),
                'port' => (int) $env('DB_PORT', 3306),
                'database' => $env('DB_DATABASE', 'flute'),
                'host' => $env('DB_HOST', 'db'),
                'charset' => 'utf8mb4',
            )),
            'driver' => 'Cycle\\Database\\Driver\\MySQL\\MySQLDriver',
            'reconnect' => true,
            'timezone' => 'UTC',
            'queryCache' => true,
            'readonlySchema' => false,
            'readonly' => false,
        )),
    ),
);
