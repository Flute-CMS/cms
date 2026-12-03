<?php

error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;

define('FLUTE_START', microtime(true));
define('BASE_PATH', dirname(__DIR__, 2) . DIRECTORY_SEPARATOR);
define('FLUTE_IONCUBE_AVAILABLE', false);
define('FLUTE_WORKER', false);
require dirname(__DIR__, 2) . '/vendor/autoload.php';
try {
    $app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
    $db = dbal()->database('default');
    $u = null;
    $rows = $db->table('users')->where('login', 'e2e_admin')->fetchAll();
    foreach ($rows as $r2) {
        if (( $r2['deleted_at'] ?? null ) === null) {
            $u = User::findByPK((int) $r2['id']);
            break;
        }
    }
    if (!$u) {
        $u = new User();
        $u->login = 'e2e_admin';
        $u->email = 'e2e@test.local';
        $u->name = 'E2E Admin';
        $u->uri = 'e2e_admin_' . bin2hex(random_bytes(4));
        $u->verified = true;
        $u->approved = true;
        $u->save();
    }
    $u->setPassword('E2ePass!2026');
    $adminRole = Role::query()->where('name', 'admin')->fetchOne();
    if ($adminRole && !in_array($adminRole->id, array_map(fn($r) => $r->id ?? 0, $u->roles ?? []), true)) {
        $u->addRole($adminRole);
    }
    $u->save();
    echo "e2e_admin id={$u->id} roles=" . count($u->roles ?? []) . "\n";
} catch (\Throwable $e) {
    echo 'FAIL: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() . "\n";
    exit(1);
}
