<?php

/**
 * Cache configuration.
 *
 * The environment wins: CACHE_DRIVER=redis with REDIS_HOST (a socket path works too). The defaults after `?:`
 * are rewritten by the installer when it finds a Redis on this server; out of the box it is the file driver.
 */

$driver = getenv('CACHE_DRIVER') ?: 'file';
// Tests point this at their own directory, so a suite never reads or fills a running site's cache.
$directory = \Flute\Core\Support\ProjectPath::resolve(getenv('CACHE_DIRECTORY') ?: 'storage/app/cache');
$redisHost = getenv('REDIS_HOST') ?: '';

if ($driver === 'redis' && $redisHost !== '') {
    $redisPort = getenv('REDIS_PORT') ?: '6379';
    $redisPassword = (string) ( getenv('REDIS_PASSWORD') ?: '' );
    $auth = $redisPassword !== '' ? ':' . rawurlencode($redisPassword) . '@' : '';

    return array(
        'driver' => 'redis',
        'client' => str_starts_with($redisHost, '/')
            ? "redis://{$auth}{$redisHost}"
            : "redis://{$auth}{$redisHost}:{$redisPort}",
        // Per site: two sites on one Redis would read each other's keys.
        'namespace' => getenv('CACHE_NAMESPACE') ?: 'flute',
        'defaultLifetime' => 0,
        'directory' => $directory,
        'stale_directory' => $directory . '_stale',
        'stale_ttl' => 86400,
        'boot_bundle' => true,
    );
}

return array(
    'driver' => 'file',
    'directory' => $directory,
    'stale_directory' => $directory . '_stale',
    'stale_ttl' => 86400,
    // One cache read for everything the boot asks for (Cache\Concerns\BundlesBootReads); false turns it off.
    'boot_bundle' => true,
);
