<?php

declare(strict_types = 1);

use Flute\Core\Api\GameLink\LinkSyncService;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Server;

/*
 * Race worker for PlayerPresenceIntegrationTest: one heartbeat of a server; two race at a shared start.
 *
 *   php presence-sync-race-worker.php <startAt> <serverId> <players json>
 */

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['HTTP_HOST'] = 'localhost';

$app = require dirname(__DIR__, 4) . '/bootstrap/app.php';
$app->get(DatabaseConnection::class)->getOrm();

[, $startAt, $serverId, $players] = $argv;
$server = Server::findByPK((int) $serverId);
$service = $app->get(LinkSyncService::class);

$wait = (float) $startAt - microtime(true);
if ($wait > 0) {
    usleep((int) ( $wait * 1_000_000 ));
}

try {
    $service->sync($server, ['players' => json_decode($players, true)]);
    echo json_encode(['ok' => true]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
