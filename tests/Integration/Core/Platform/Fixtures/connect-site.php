<?php

declare(strict_types = 1);

/*
 * Another process links the site to the platform, as the admin's connect request does.
 *
 *   php connect-site.php <installation id>
 */

use Flute\Core\Platform\Storage\PlatformInstallationStore;

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['HTTP_HOST'] = 'localhost';

require dirname(__DIR__, 5) . '/bootstrap/app.php';

try {
    ( new PlatformInstallationStore() )->saveBinding('', [
        'installation_token' => 'queue-token',
        'installation' => ['id' => $argv[1]],
    ]);
    echo 'linked';
} catch (Throwable $e) {
    echo $e::class . ': ' . $e->getMessage();
}
