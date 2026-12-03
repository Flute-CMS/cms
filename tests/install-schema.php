<?php

declare(strict_types = 1);

/**
 *   php tests/install-schema.php
 *
 * Builds the schema of an EMPTY database (DB_* env) the way the install wizard does: its `schema` stage, then its
 * `tables` stage in a new process, since the connection that ran the first still remembers the database without
 * the entity tables. Shipped migrations alone cannot build a fresh database: some alter tables only the entity
 * baseline creates. The baseline migration it writes lands in storage/app/baseline-migrations, as on a real install.
 * It ends with the two accounts an installed site has at the least: the owner and one member.
 */

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Installer\Services\SchemaInstaller;

define('FLUTE_START', microtime(true));
define('BASE_PATH', dirname(__DIR__) . DIRECTORY_SEPARATOR);

$app = require BASE_PATH . 'bootstrap/app.php';
$schema = app(SchemaInstaller::class);

if (getenv('FLUTE_SCHEMA_STAGE') === 'tables') {
    $schema->install();
    $schema->seed();

    // The wizard's next step creates the owner. Tests read a site that has one, and a second account to tell it from.
    foreach (['owner' => 'admin', 'member' => null] as $login => $roleName) {
        $user = new User();
        $user->login = $login;
        $user->name = ucfirst($login);
        $user->email = $login . '@example.test';
        $user->verified = true;
        $user->setPassword(bin2hex(random_bytes(16)));
        $role = $roleName === null ? null : Role::findOne(['name' => $roleName]);

        if ($role !== null) {
            $user->addRole($role);
        }

        $user->save();
    }

    echo "Entity tables built, reference data seeded, owner and member accounts created.\n";
    exit(0);
}

$connection = app(DatabaseConnection::class);
$connection->getOrm();
$database = $connection->getDbal()->database();

$name = (string) getenv('DB_DATABASE');

// A fresh install only: on a database that has tables the baseline would be a diff against whatever is there.
// Boot itself creates the migrations log.
foreach ($database->getTables() as $table) {
    if ($table->getName() !== 'migrations') {
        fwrite(STDERR, "Database {$name} already has tables ({$table->getFullName()}, …); nothing done.\n");
        exit(1);
    }
}

$schema->prepare();
echo "Migrations settled in {$name}.\n";

putenv('FLUTE_SCHEMA_STAGE=tables');
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__), $code);
exit($code);
