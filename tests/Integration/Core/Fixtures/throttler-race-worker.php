<?php

declare(strict_types = 1);

/*
 * Race worker for ThrottlerRaceIntegrationTest: one throttle call; prints tokens left or the refusal.
 *
 *   php throttler-race-worker.php <startAt> <criterion> <simulated 0|1>
 */

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['HTTP_HOST'] = 'localhost';

$app = require dirname(__DIR__, 4) . '/bootstrap/app.php';

[, $startAt, $criterion, $simulated] = $argv;

$throttler = throttler();

$wait = (float) $startAt - microtime(true);
if ($wait > 0) {
    usleep((int) ( $wait * 1_000_000 ));
}

try {
    echo 'ok:' . $throttler->throttle(['action' => $criterion], 5, 60, 1, $simulated === '1', null, true);
} catch (Throwable $e) {
    echo get_class($e) . ': ' . $e->getMessage();
}
