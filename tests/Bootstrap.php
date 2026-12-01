<?php

declare(strict_types = 1);

error_reporting(E_ALL);

$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'test';
$_ENV['FLUTE_TESTING'] = $_SERVER['FLUTE_TESTING'] = '1';

// Deterministic 32-byte aes-256-cbc key for integration tests (not a production secret).
$appKey = $_ENV['APP_KEY'] ?? $_SERVER['APP_KEY'] ?? getenv('APP_KEY');
if ($appKey === false || $appKey === '' || $appKey === null) {
    $testKey = base64_encode(str_repeat('a', 32));
    $_ENV['APP_KEY'] = $_SERVER['APP_KEY'] = $testKey;
    putenv('APP_KEY=' . $testKey);
}

// A parallel worker (paratest) gets its own cache, Studio files, app icons and — when the clones exist — database.
$worker = (string) getenv('TEST_TOKEN');
if ($worker !== '') {
    foreach ([
        'CACHE_DIRECTORY',
        'STUDIO_ASSETS_DIRECTORY',
        'APP_ICONS_DIRECTORY',
        'VIEWS_DIRECTORY',
        'TRANSLATIONS_DIRECTORY',
        'WORKER_GENERATION_FILE',
    ] as $key) {
        $base = rtrim((string) getenv($key), '/');
        // Unset, the suffix alone would be a relative folder in the repository root; a spawned process inherits it suffixed.
        if ($base === '' || str_ends_with($base, '-w' . $worker)) {
            continue;
        }
        $own = $base . '-w' . $worker;
        $_ENV[$key] = $_SERVER[$key] = $own;
        putenv($key . '=' . $own);
    }
    // One Redis serves every worker: sharing a namespace, a worker would read and clear its neighbour's keys.
    $namespace = (string) ( getenv('CACHE_NAMESPACE') ?: 'flute' );
    if (!str_ends_with($namespace, '-w' . $worker)) {
        $_ENV['CACHE_NAMESPACE'] = $_SERVER['CACHE_NAMESPACE'] = $namespace . '-w' . $worker;
        putenv('CACHE_NAMESPACE=' . $namespace . '-w' . $worker);
    }
    if (getenv('TEST_DB_PER_WORKER') === '1') {
        $own = getenv('DB_DATABASE') . '_' . $worker;
        $_ENV['DB_DATABASE'] = $_SERVER['DB_DATABASE'] = $own;
        putenv('DB_DATABASE=' . $own);
    }
}

// One value for every test, so no file defines its own.
defined('BASE_PATH') || define('BASE_PATH', dirname(__DIR__) . DIRECTORY_SEPARATOR);

// Settings a test saves land here, never in config/; every process starts without them.
$savedSettings = BASE_PATH . 'storage/app/config-test' . ( $worker !== '' ? '-w' . $worker : '' );
$_ENV['CONFIG_WRITE_DIRECTORY'] = $_SERVER['CONFIG_WRITE_DIRECTORY'] = $savedSettings;
putenv('CONFIG_WRITE_DIRECTORY=' . $savedSettings);
array_map('unlink', glob($savedSettings . '/*.php') ?: []);

// The compiled ORM schema of the test database, never the one the dev site serves; processes a test spawns inherit it.
$schemaDirectory = BASE_PATH . 'storage/app/orm-test' . ( $worker !== '' ? '-w' . $worker : '' );
$_ENV['ORM_SCHEMA_DIRECTORY'] = $_SERVER['ORM_SCHEMA_DIRECTORY'] = $schemaDirectory;
putenv('ORM_SCHEMA_DIRECTORY=' . $schemaDirectory);

require_once dirname(__DIR__) . '/app/Helpers/Env.php';
require dirname(__DIR__) . '/vendor/autoload.php';
