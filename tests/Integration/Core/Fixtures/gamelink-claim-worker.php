<?php

declare(strict_types = 1);

use Flute\Core\Servers\CommandDeliveryQueue;

/*
 * Race worker for GameLinkIntegrationTest: claim mode prints claimed ids as JSON; consume mode prints the replay-slot winner.
 *
 *   php gamelink-claim-worker.php <startAt> <serverId>
 *   php gamelink-claim-worker.php <startAt> consume <signature>
 */

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['HTTP_HOST'] = 'localhost';

$app = require dirname(__DIR__, 4) . '/bootstrap/app.php';

[, $startAt, $serverId] = $argv;
$signature = $argv[3] ?? '';

$wait = (float) $startAt - microtime(true);
if ($wait > 0) {
    usleep((int) ( $wait * 1_000_000 ));
}

if ($serverId === 'consume') {
    echo json_encode([\Flute\Core\Api\GameLink\LinkSignature::consume($signature)]);

    return;
}

$ids = [];
for ($i = 0; $i < 20; $i++) {
    foreach (app(CommandDeliveryQueue::class)->claimBatch((int) $serverId, 3) as $row) {
        $ids[] = (int) $row['id'];
    }
}

echo json_encode($ids);
