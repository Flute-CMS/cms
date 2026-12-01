#!/bin/sh
# =============================================================================
# Flute CMS — MariaDB backup runner
#
# Runs inside the `db-backup` compose service (mariadb:11 image). Dumps the
# database to /backup as a gzipped SQL file, then prunes old archives.
#
# Required env (compose passes these):
#   DB_HOST                 hostname of the MariaDB container (e.g. "db")
#   DB_NAME                 database name to dump
#   DB_USER                 user (root recommended for full coverage)
#   DB_PASSWORD             password for DB_USER
#   BACKUP_RETENTION_DAYS   age threshold for pruning (default 7)
#
# Output:
#   /backup/<DB_NAME>-YYYYMMDD-HHMMSS.sql.gz
# =============================================================================

set -eu

: "${DB_HOST:?DB_HOST is required}"
: "${DB_NAME:?DB_NAME is required}"
: "${DB_USER:?DB_USER is required}"
: "${DB_PASSWORD:?DB_PASSWORD is required}"

RETENTION_DAYS="${BACKUP_RETENTION_DAYS:-7}"
BACKUP_DIR="/backup"
TS="$(date -u +%Y%m%d-%H%M%S)"
TARGET="${BACKUP_DIR}/${DB_NAME}-${TS}.sql.gz"
TMP="${TARGET}.partial"
STATUS="${TARGET}.status"

mkdir -p "$BACKUP_DIR"

log() { printf '[db-backup %s] %s\n' "$(date -u +%H:%M:%S)" "$*"; }

log "Dumping ${DB_NAME} from ${DB_HOST} → ${TARGET}"

# --single-transaction makes the dump consistent on InnoDB without taking a
# global lock. --quick streams rows row-by-row to keep memory flat.
# A pipeline reports the status of gzip, which succeeds on an empty stream: the
# status of the dump itself goes through a file.
{
    MYSQL_PWD="$DB_PASSWORD" mariadb-dump \
        --host="$DB_HOST" \
        --user="$DB_USER" \
        --single-transaction \
        --quick \
        --routines \
        --triggers \
        --events \
        --default-character-set=utf8mb4 \
        --no-tablespaces \
        "$DB_NAME" \
        && echo ok > "$STATUS"
} | gzip -9 > "$TMP"

if [ ! -f "$STATUS" ]; then
    rm -f "$TMP"
    log "FAILED: mariadb-dump did not finish; no archive was written and none was pruned" >&2
    exit 1
fi
rm -f "$STATUS"

mv "$TMP" "$TARGET"
SIZE="$(wc -c < "$TARGET" | tr -d ' ')"
log "Wrote ${TARGET} (${SIZE} bytes)"

# Retention prune. Use mtime so newly-restored archives aren't accidentally
# rotated out on the first run after a restore.
if [ "$RETENTION_DAYS" -gt 0 ]; then
    log "Pruning archives older than ${RETENTION_DAYS} day(s)"
    find "$BACKUP_DIR" \
        -maxdepth 1 \
        -type f \
        -name "${DB_NAME}-*.sql.gz" \
        -mtime "+${RETENTION_DAYS}" \
        -print -delete || true
fi

log "Done"
