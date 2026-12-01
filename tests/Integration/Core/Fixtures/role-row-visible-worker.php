<?php

declare(strict_types = 1);

/*
 * A second connection for RoleChangeAnnouncedTest: is the account's role row committed, and is the rank lock free.
 * Prints "<stored|missing> <free|locked>" or the error.
 *
 *   php role-row-visible-worker.php <user id> <role id>
 */

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['HTTP_HOST'] = 'localhost';

$app = require dirname(__DIR__, 4) . '/bootstrap/app.php';

[, $user, $role] = $argv;

try {
    $stored = db()
        ->select('id')
        ->from('user_roles')
        ->where(['user_id' => (int) $user, 'role_id' => (int) $role])
        ->count() === 1;

    try {
        db()->transaction(static function (): void {
            db()->query('SELECT id FROM ' . db()->getPrefix() . 'roles ORDER BY id FOR UPDATE NOWAIT')->fetchAll();
        });
        $free = true;
    } catch (Throwable) {
        $free = false;
    }

    echo ( $stored ? 'stored' : 'missing' ) . ' ' . ( $free ? 'free' : 'locked' );
} catch (Throwable $e) {
    echo get_class($e) . ': ' . $e->getMessage();
}
