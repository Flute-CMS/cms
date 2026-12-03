#!/usr/bin/env sh
# Build/refresh the ISOLATED integration-test database (flute_test) as a clone of
# the working `flute` database (structure + data). The integration suite points at
# flute_test (phpunit.xml.dist <env name="DB_DATABASE" value="flute_test">), so a
# test run can never mutate the live dev DB.
#
# Run from the host (drives the flute-db container):
#   sh tests/setup-test-db.sh
#
# Re-run whenever the dev schema changes (new migration, new entity) so the test
# clone stays in sync. Idempotent: drops and recreates flute_test each time.
set -e

SRC="${TEST_DB_SOURCE:-flute}"
DST="${TEST_DB_NAME:-flute_test}"
DB_CONTAINER="${DB_CONTAINER:-flute-db}"

echo "Cloning ${SRC} -> ${DST} (structure + data)…"
docker exec "$DB_CONTAINER" sh -lc "
  mariadb -uroot -p\"\$MYSQL_ROOT_PASSWORD\" -e \
    'DROP DATABASE IF EXISTS \`${DST}\`; CREATE DATABASE \`${DST}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;'
  mariadb-dump -uroot -p\"\$MYSQL_ROOT_PASSWORD\" ${SRC} | mariadb -uroot -p\"\$MYSQL_ROOT_PASSWORD\" ${DST}
  mariadb -uroot -p\"\$MYSQL_ROOT_PASSWORD\" -e \
    'GRANT ALL PRIVILEGES ON \`${DST}\`.* TO \"flute\"@\"%\"; FLUSH PRIVILEGES;'
"
# Parallel runs (php tests/parallel.php integration) give every worker its own copy: ${DST}_1 … ${DST}_N.
WORKERS="${TEST_DB_WORKERS:-0}"
i=1
while [ "$i" -le "$WORKERS" ]; do
  docker exec "$DB_CONTAINER" sh -lc "
    mariadb -uroot -p\"\$MYSQL_ROOT_PASSWORD\" -e \
      'DROP DATABASE IF EXISTS \`${DST}_${i}\`; CREATE DATABASE \`${DST}_${i}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL PRIVILEGES ON \`${DST}_${i}\`.* TO \"flute\"@\"%\";'
    mariadb-dump -uroot -p\"\$MYSQL_ROOT_PASSWORD\" ${DST} | mariadb -uroot -p\"\$MYSQL_ROOT_PASSWORD\" ${DST}_${i}
  " &
  i=$((i + 1))
done
wait
# A cache built against the old copies would serve rows the new ones no longer have.
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
rm -rf "$ROOT"/storage/app/cache-test "$ROOT"/storage/app/cache-test_stale "$ROOT"/storage/app/cache-test-w*
[ "$WORKERS" -gt 0 ] && echo "Worker copies: ${DST}_1 … ${DST}_${WORKERS}."
echo "Done. Integration tests now run against ${DST}."
