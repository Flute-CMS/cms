<?php

declare(strict_types = 1);

use Cycle\Database\Config\DatabaseConfig;
use Cycle\Database\Config\MySQL\TcpConnectionConfig;
use Cycle\Database\Config\MySQLDriverConfig;
use Cycle\Database\DatabaseManager;
use Flute\Core\Database\Entities\SiteVersion;
use Flute\Core\Modules\Studio\Revisions\VersionStore;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Site\SitePublisher;

/*
 * Writes versions in its own connection, released with the other workers at one moment; prints `ok` or the error.
 * A publish goes the whole way through SitePublisher: the css layer gets a new draft, then goes live with its version.
 * The connection comes from the environment the test wrapper exports (DB_HOST, DB_PORT, DB_USERNAME, DB_PASSWORD).
 *
 *   php version-race-worker.php <gate> <database> <prefix> <kind> <label> <count> <keep>
 */

require dirname(__DIR__, 4) . '/vendor/autoload.php';

[, $gate, $database, $prefix, $kind, $label, $count, $keep] = $argv;

$db = ( new DatabaseManager(new DatabaseConfig([
    'default' => 'default',
    'databases' => ['default' => ['connection' => 'mysql', 'prefix' => $prefix]],
    'connections' => [
        'mysql' => new MySQLDriverConfig(connection: new TcpConnectionConfig(
            database: $database,
            host: (string) getenv('DB_HOST'),
            port: (int) getenv('DB_PORT'),
            user: (string) getenv('DB_USERNAME'),
            password: (string) getenv('DB_PASSWORD'),
        )),
    ],
])) )->database();
$store = new VersionStore($db, (int) $keep);
$layers = new SiteLayers($db);
$publisher = new SitePublisher($db, $layers, null, null, (int) $keep);

\Flute\Tests\Support\Race::await($gate);

try {
    for ($i = 0; $i < (int) $count; $i++) {
        $title = $label . '-' . $i;

        if ($kind === SiteVersion::PUBLISH) {
            $layers->write('css', '/*' . $title . '*/', $layers->get('css')['revision']);
            $publisher->publish(['css'], [], $title);

            continue;
        }

        $store->record(
            $kind,
            [
                'layers' => [],
                'docs' => [
                    990_001 => ['name' => 'Home', 'doc' => ['meta' => ['title' => $title]]],
                    990_002 => ['name' => 'FAQ', 'doc' => ['meta' => ['title' => 'FAQ']]],
                ],
            ],
            [],
            $title,
        );
    }
    echo 'ok';
} catch (Throwable $e) {
    echo get_class($e) . ': ' . $e->getMessage();
}
