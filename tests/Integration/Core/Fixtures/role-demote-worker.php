<?php

declare(strict_types = 1);

/*
 * Race worker for the rank tests: a boss moving two roles under the rank lock, held open a while before the
 * commit; with a permission named, the first role is given it too. Touches <marker> once the lock is held, so
 * the caller starts its write against a held lock whatever the machine's load. Prints "<locked at> <released at>"
 * (microtime) or the error.
 *
 *   php role-demote-worker.php <marker> <role id> <new rank> <other role id> <its new rank> <hold ms> [<permission>]
 */

use Flute\Admin\Packages\Roles\Support\RoleRanks;

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['HTTP_HOST'] = 'localhost';

$app = require dirname(__DIR__, 4) . '/bootstrap/app.php';

[, $marker, $role, $rank, $other, $otherRank, $hold] = $argv;
$permission = $argv[7] ?? null;

try {
    $locked = 0.0;
    $released = 0.0;
    db()->transaction(static function () use (
        $marker,
        $role,
        $rank,
        $other,
        $otherRank,
        $hold,
        $permission,
        &$locked,
        &$released,
    ): void {
        RoleRanks::lock();
        $locked = microtime(true);
        touch($marker);
        db()->update('roles', ['priority' => (int) $rank], ['id' => (int) $role])->run();
        db()->update('roles', ['priority' => (int) $otherRank], ['id' => (int) $other])->run();
        if ($permission !== null) {
            db()
                ->insert('role_permissions')
                ->values([
                    'role_id' => (int) $role,
                    'permission_id' => db()
                        ->select('id')
                        ->from('permissions')
                        ->where('name', $permission)
                        ->run()
                        ->fetchColumn(),
                ])
                ->run();
        }
        usleep((int) $hold * 1000);
        $released = microtime(true);
    });
    echo $locked . ' ' . $released;
} catch (Throwable $e) {
    echo get_class($e) . ': ' . $e->getMessage();
}
