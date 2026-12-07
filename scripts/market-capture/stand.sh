#!/bin/sh
# A copy of the dev database with test names, emails and webhooks scrubbed, served on its own port with its own
# caches and app.url, so captures never touch the dev site. Starts only what is down; --fresh copies the database again.
# Given a market/ folder, it turns that module on, stores the settings its capture.json names and applies its seed.sql.
# Prints the stand address on success.
set -eu

ROOT=$(cd "$(dirname "$0")/../.." && pwd)
PORT=${MARKET_STAND_PORT:-19650}
DB=${MARKET_STAND_DB:-flute_market}
URL="http://localhost:$PORT"
DIR="$ROOT/storage/app/cache-market"
PW=$(docker exec flute-db printenv MYSQL_ROOT_PASSWORD)

sql() { docker exec -i -e MYSQL_PWD="$PW" flute-db mariadb -uroot "$@"; }

export DB_HOST=127.0.0.1 DB_PORT=3307 DB_USERNAME=root DB_PASSWORD="$PW" DB_DATABASE="$DB" \
  CACHE_DIRECTORY="$DIR" ORM_SCHEMA_DIRECTORY="$DIR-orm" CONFIG_WRITE_DIRECTORY="$DIR-config" \
  VIEWS_DIRECTORY="$DIR-views" TRANSLATIONS_DIRECTORY="$DIR-tr" WORKER_GENERATION_FILE="$DIR-gen/worker" \
  STAND_URL="$URL"

cd "$ROOT"

FRESH=
MARKET=
for arg in "$@"; do
  case "$arg" in
    --fresh) FRESH=1 ;;
    *) MARKET=$arg ;;
  esac
done

if [ -n "$FRESH" ] || ! sql -e "use $DB" 2>/dev/null; then
  echo "copying the dev database into $DB" >&2
  sql -e "drop database if exists $DB; create database $DB"
  docker exec -e MYSQL_PWD="$PW" flute-db sh -c "mariadb-dump -uroot --single-transaction --routines --events flute | mariadb -uroot $DB"
  php -d memory_limit=1G tests/e2e/ensure-admin.php >/dev/null
  rm -rf "$DIR" "$DIR-orm" "$DIR-views" "$DIR-tr" "$DIR-config"
fi
# The game admin systems' tables the dev site reads; the stand gets a copy of its own to fill.
if [ -n "$FRESH" ] || ! sql -e "use ${DB}_plugins" 2>/dev/null; then
  sql -e "drop database if exists ${DB}_plugins; create database ${DB}_plugins"
  docker exec -e MYSQL_PWD="$PW" flute-db sh -c "mariadb-dump -uroot --single-transaction flute_demo_plugins | mariadb -uroot ${DB}_plugins"
fi
# The site reaches those tables as the account its connections name, which needs the copy granted too.
for user in $(sql -N "$DB" -e "SELECT DISTINCT JSON_VALUE(additional, '$.user') FROM flute_database_connections WHERE dbname IN ('flute_demo_plugins', '${DB}_plugins')"); do
  sql -e "GRANT ALL PRIVILEGES ON \`${DB}_plugins\`.* TO '$user'@'%'"
done
# Runs every time, so what one module's seed switched on does not linger into another module's shots.
sql "$DB" < scripts/market-capture/stand.sql
# Modules kept out of every shot but their own (prepare.php turns the shot module back on): names from
# MARKET_STAND_OFF, else one per line in the ignored config-dev/market-stand-off.
OFF=${MARKET_STAND_OFF-$(cat config-dev/market-stand-off 2>/dev/null || true)}
for name in $OFF; do
  case "$name" in
    *[!A-Za-z0-9]*) echo "not a module name: $name" >&2; exit 1 ;;
  esac
  sql "$DB" -e "UPDATE flute_modules SET status = 'disabled' WHERE name = '$name'"
  # The core hides an inactive module's navbar items, but footer links are typed by hand and would lead nowhere.
  for url in $(php -r '
    $menu = json_decode((string) @file_get_contents($argv[1]), true)["menu"] ?? [];
    foreach (isset($menu["url"]) ? [$menu] : $menu as $item) {
        $url = preg_replace("/\{@[^:}]+:([^}]+)\}/", "\$1", (string) ($item["url"] ?? ""));
        if (preg_match("#^/[a-z0-9_/-]+$#", $url)) echo $url, "\n";
    }' "app/Modules/$name/module.json"); do
    sql "$DB" -e "DELETE FROM flute_footer_items WHERE url = '$url' OR url LIKE '$url/%'"
  done
done
# A dev site without the game admin tables has no admins to show.
if sql "${DB}_plugins" -e "SELECT 1 FROM sa_admins LIMIT 0" >/dev/null 2>&1; then
sql "${DB}_plugins" <<SQL
INSERT INTO sa_admins (player_name, player_steamid, immunity, created)
SELECT p.name, i.external_ref, 50, NOW() - INTERVAL 40 DAY
FROM $DB.flute_players p JOIN $DB.flute_player_identities i ON i.player_id = p.id AND i.type = 'steam'
WHERE p.name IN ('HeadHunter', 'Кирпич', 'Морковка', 'frostbyte', 'Призрак')
  AND NOT EXISTS (SELECT 1 FROM sa_admins a WHERE a.player_steamid COLLATE utf8mb4_unicode_ci = i.external_ref);
SQL
fi

# A file in the write directory replaces its config whole, so it carries the merged dev config plus the stand's own.
mkdir -p "$DIR-config" "$DIR-gen"
php -r '
$app = require "config/app.php";
if (is_file("config-dev/app.php")) {
    $app = array_replace_recursive($app, require "config-dev/app.php");
}
$app = array_replace_recursive($app, [
    "url" => getenv("STAND_URL"),
    "description" => "",
    "debug" => false,
    "development_mode" => false,
    "tips" => false,
    "announcements_enabled" => false,
    "session" => ["driver" => "file"],
    // Steam would hand back the real avatars of the accounts the dev site met on real servers; a module that shows
    // Steam itself gets a key for its shot through MARKET_STAND_STEAM_API.
    "steam_api" => (string) getenv("MARKET_STAND_STEAM_API"),
]);
file_put_contents(getenv("CONFIG_WRITE_DIRECTORY") . "/app.php", "<?php\n\nreturn " . var_export($app, true) . ";\n");
'
chmod 600 "$DIR-config/app.php"
if [ -n "$MARKET" ]; then
  php -d memory_limit=1G scripts/market-capture/prepare.php "$MARKET" >&2
  if [ -f "$MARKET/seed.sql" ]; then
    sql "$DB" < "$MARKET/seed.sql"
  fi
fi
# Module code may have changed since the last capture; translations and the manifest are cached.
php -d memory_limit=1G flute cache:clear >/dev/null
if [ -n "$MARKET" ]; then
  php -d memory_limit=1G scripts/market-capture/prepare.php "$MARKET" cache >&2
fi

if ! lsof -nP -tiTCP:"$PORT" -sTCP:LISTEN >/dev/null 2>&1; then
  nohup php -d memory_limit=1G flute serve --no-jobs --port="$PORT" >> "$DIR-gen/serve.log" 2>&1 &
fi

i=0
until curl -fsS -m 90 -o /dev/null "$URL/"; do
  i=$((i + 1))
  [ "$i" -ge 90 ] && { echo "the stand did not answer on $URL, see $DIR-gen/serve.log" >&2; exit 1; }
  sleep 1
done
echo "$URL"
