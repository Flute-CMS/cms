<?php

declare(strict_types = 1);

/*
 * Race worker for RoleRankRaceTest: places a role at the asked rank in one transaction and holds it open a while.
 * Prints "<rank> <locked at> <released at>" (microtime; released = just before the commit) or the error.
 *
 *   php role-rank-race-worker.php <startAt> <name> <rank> <hold ms>
 */

use Flute\Admin\Packages\Roles\Support\RoleRanks;

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['HTTP_HOST'] = 'localhost';

$app = require dirname(__DIR__, 4) . '/bootstrap/app.php';

[, $startAt, $name, $rank, $hold] = $argv;

$wait = (float) $startAt - microtime(true);
if ($wait > 0) {
    usleep((int) ( $wait * 1_000_000 ));
}

try {
    $locked = 0.0;
    $released = 0.0;
    $placed = db()->transaction(static function () use ($name, $rank, $hold, &$locked, &$released): int {
        $placed = RoleRanks::place((int) $rank);
        $locked = microtime(true);
        db()
            ->insert('roles')
            ->values(['name' => $name, 'priority' => $placed, 'created_at' => date('Y-m-d H:i:s')])
            ->run();
        usleep((int) $hold * 1000);
        $released = microtime(true);

        return $placed;
    });
    echo $placed . ' ' . $locked . ' ' . $released;
} catch (Throwable $e) {
    echo get_class($e) . ': ' . $e->getMessage();
}
