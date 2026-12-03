<?php

declare(strict_types = 1);

/*
 * Race worker for InboxClaimsTest: one moderator takes the record; prints took:<user> or taken:<holder>.
 *
 *   php inbox-claim-race-worker.php <startAt> <source> <userId>
 */

use Flute\Core\Moderation\ClaimTaken;
use Flute\Core\Moderation\InboxClaims;

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['HTTP_HOST'] = 'localhost';

$app = require dirname(__DIR__, 4) . '/bootstrap/app.php';

[, $startAt, $source, $userId] = $argv;

$claims = app(InboxClaims::class);
db()->select()->from('inbox_claims')->count();

$wait = (float) $startAt - microtime(true);
if ($wait > 0) {
    usleep((int) ( $wait * 1_000_000 ));
}

try {
    $claims->take($source, 'race', (int) $userId);
    echo 'took:' . $userId;
} catch (ClaimTaken $taken) {
    echo 'taken:' . $taken->holderId;
} catch (Throwable $e) {
    echo get_class($e) . ': ' . $e->getMessage();
}
