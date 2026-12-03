#!/usr/bin/env sh
# Brings every integration-test database copy up to the schema of the whole tree: core migrations
# (app/Core/Database/Migrations, read together with storage/migrations) and the migrations of every module under
# app/Modules, installed in that copy or not.
# Module rows in flute_modules are left as they are; only tables are added.
#
#   sh tests/prepare-module-dbs.sh                    # every flute_test* database
#   sh tests/prepare-module-dbs.sh flute_test_61 …    # only these
#
# Run from the repo root. A database whose name does not start with flute_test is refused, and the
# connection is checked with SELECT DATABASE() before anything runs, so the dev database is never touched.
set -e
cd "$(dirname "$0")/.."

export DB_HOST=127.0.0.1 DB_PORT=3307 APP_ENV=test FLUTE_TESTING=1
DB_USERNAME="$(docker exec flute-db printenv MYSQL_USER)"
DB_PASSWORD="$(docker exec flute-db printenv MYSQL_PASSWORD)"
export DB_USERNAME DB_PASSWORD

dbs="$*"
[ -n "$dbs" ] || dbs=$(docker exec flute-db sh -lc 'mariadb -uroot -p"$MYSQL_ROOT_PASSWORD" -N -e "SHOW DATABASES LIKE \"flute\\_test%\""')

for db in $dbs; do
  case "$db" in flute_test*) ;; *) echo "$db: refused, not a test database" >&2; exit 1 ;; esac
  tmp="storage/app/cache-test-prep-$db"
  DB_DATABASE="$db" CACHE_DIRECTORY="$tmp/cache" ORM_SCHEMA_DIRECTORY="$tmp/orm" CONFIG_WRITE_DIRECTORY="$tmp/config" \
    php -d opcache.enable_cli=0 -d memory_limit=1G <<'PHP' || { rm -rf "$tmp"; exit 1; }
<?php
define('FLUTE_START', microtime(true));
define('BASE_PATH', getcwd() . DIRECTORY_SEPARATOR);
$app = require BASE_PATH . 'bootstrap/app.php';
$db = app(Flute\Core\Database\DatabaseConnection::class);
$want = getenv('DB_DATABASE');
$row = $db->getDbal()->database()->query('SELECT DATABASE() AS name')->fetch();
if (($row['name'] ?? null) !== $want || !str_starts_with($want, 'flute_test')) {
    fwrite(STDERR, "connected to " . var_export($row['name'] ?? null, true) . ", expected {$want}; nothing done\n");
    exit(1);
}
$dirs = ['core' => BASE_PATH . 'app/Core/Database/Migrations'];
foreach (glob(BASE_PATH . 'app/Modules/*/database/migrations', GLOB_ONLYDIR) ?: [] as $dir) {
    $dirs[basename(dirname($dir, 2))] = $dir;
}
// A module's migration may need another module's table: repeat while anything still moves.
$applied = 0;
do {
    $errors = [];
    $moved = false;
    foreach ($dirs as $label => $dir) {
        try {
            $done = $db->runMigrations($dir);
        } catch (Throwable $e) {
            $errors[$label] = $e->getMessage();
            continue;
        }
        $applied += count($done);
        $moved = $moved || $done !== [];
    }
} while ($errors !== [] && $moved);
echo "{$want}: {$applied} applied" . ($errors === [] ? '' : '; failed: ' . json_encode($errors, JSON_UNESCAPED_UNICODE)) . "\n";
exit($errors === [] ? 0 : 1);
PHP
  rm -rf "$tmp" "storage/app/cache-test-w${db##*_}" "storage/app/cache-test-w${db##*_}_stale" "storage/app/orm-test-w${db##*_}"
done
