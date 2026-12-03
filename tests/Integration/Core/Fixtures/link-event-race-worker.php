<?php

declare(strict_types = 1);

/*
 * Race worker for GameLinkEventRaceIntegrationTest: one sync with a shared event id; prints <accepted>:<duplicates>.
 *
 *   php link-event-race-worker.php <startAt> <serverId> <eventId>
 */

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['HTTP_HOST'] = 'localhost';

$app = require dirname(__DIR__, 4) . '/bootstrap/app.php';

[, $startAt, $serverId, $eventId] = $argv;

try {
    $app->get(Flute\Core\Database\DatabaseConnection::class)->getOrm();
    $server = Flute\Core\Database\Entities\Server::findByPK((int) $serverId);
    $events = app(Flute\Core\Api\GameLink\LinkEvents::class);

    $wait = (float) $startAt - microtime(true);
    if ($wait > 0) {
        usleep((int) ( $wait * 1_000_000 ));
    }

    $result = $events->receive($server, [['type' => 'unit.race', 'id' => $eventId]], false);
    echo $result['accepted'] . ':' . $result['duplicates'];
} catch (Throwable $e) {
    echo get_class($e) . ': ' . $e->getMessage();
}
