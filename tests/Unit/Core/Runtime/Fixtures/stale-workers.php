<?php

declare(strict_types = 1);

// Stands in for a server with STALE_WORKERS stale idle workers: each refuses one request, then fresh ones answer.
// FOREIGN=1 is another server on that address: it answers like a worker, without this site's marker.
require_once __DIR__ . '/../../../../../app/Core/Runtime/WorkerSweep.php';

$marker = getenv('FOREIGN') === '1'
    ? []
    : [
        \Flute\Core\Runtime\WorkerSweep::HEADER
            . ': '
            . \Flute\Core\Runtime\WorkerSweep::marker((string) file_get_contents((string) getenv('STALE_GENERATION'))),
    ];

$counter = getenv('STALE_COUNTER');
$handle = fopen($counter, 'c+');
flock($handle, LOCK_EX);
$seen = (int) stream_get_contents($handle);
ftruncate($handle, 0);
rewind($handle);
fwrite($handle, (string) ( $seen + 1 ));
flock($handle, LOCK_UN);

array_map('header', $marker);

if ($seen < (int) getenv('STALE_WORKERS')) {
    http_response_code(503);
    header('X-Flute-Restarting: 1');

    return;
}

http_response_code(isset($_SERVER['HTTP_X_FLUTE_RESTART_PROBE']) ? 204 : 400);
