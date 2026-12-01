<?php

declare(strict_types = 1);

use Flute\Core\Database\Entities\Server;
use Flute\Core\Servers\GameAction;
use Flute\Core\Servers\GameActions;

/*
 * Race worker for GameDeliveryIntegrationTest: one action with a shared dedupe key; prints the delivery id.
 *
 *   php game-action-race-worker.php <startAt> <serverId> <dedupeKey>
 */

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['HTTP_HOST'] = 'localhost';

$app = require dirname(__DIR__, 4) . '/bootstrap/app.php';

[, $startAt, $serverId, $key] = $argv;

$server = Server::findByPK((int) $serverId);

$wait = (float) $startAt - microtime(true);
if ($wait > 0) {
    usleep((int) ( $wait * 1_000_000 ));
}

echo
    json_encode([
        app(GameActions::class)->send(
            $server,
            GameAction::MessageBroadcast,
            ['text' => 'race'],
            'phpunit',
            dedupeKey: $key,
        )->id,
    ])
;
