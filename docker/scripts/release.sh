#!/bin/sh
# =============================================================================
# Flute CMS — brings a site up to the release baked into the image
#
# Runs once in the `release` compose service before php, cron and queue start.
# The stack bind-mounts config/, i18n/, storage/ and app/Themes/ from the host,
# so a new image alone changes none of the release files in them. When the
# image differs from the one this site last ran, this script:
#
#   1. copies translations, icon sprites and the standard theme from the
#      image over the mounted ones, and removes the files the previous release
#      shipped and this one does not (core migrations copied into
#      storage/migrations by older images go this way too);
#   2. adds the config keys this release introduced to config/*.php — saved
#      settings are kept, a key the owner removed stays removed;
#   3. applies pending migrations (this step runs on every start);
#   4. drops the caches built from the old files and rebuilds the compiled ones.
#
# A failure stops the stack from starting on a half-updated site.
# =============================================================================

set -eu

APP=/var/www/html
RELEASE=/usr/local/share/flute/release
STATE="$APP/storage/app/update/release"

log() { printf '[release] %s\n' "$*"; }

cd "$APP"

changed=0
# The dev image carries no copy: there the mounted working tree is the source.
if [ -f "$RELEASE/id" ] && ! cmp -s "$RELEASE/id" "$STATE/id"; then
    changed=1
    log "new release $(cut -c1-12 "$RELEASE/id"): updating translations, icons, the standard theme and config defaults"

    if [ -f "$STATE/files" ]; then
        LC_ALL=C comm -23 "$STATE/files" "$RELEASE/files" | while IFS= read -r file; do
            rm -f -- "$APP/$file"
        done
    fi

    cp -R "$RELEASE/tree/." "$APP/"

    # Without the config of the previous release there is no telling a new key from one the owner removed:
    # the first run only records this release, later ones add what is new.
    php -r '
        require "/var/www/html/vendor/autoload.php";
        $written = (new Flute\Core\Update\Updaters\ConfigDefaultsMerger())
            ->merge($argv[1], $argv[2], is_dir($argv[3]) ? $argv[3] : null);
        echo "[release] config files written: ", $written === [] ? "none" : implode(", ", $written), PHP_EOL;
    ' "$RELEASE/config" "$APP/config" "$STATE/config"
fi

# An installed site has its tables; before the install wizard ran there is nothing to migrate, and the wizard
# applies the migrations itself.
if php -r 'exit((require "/var/www/html/config/installer.php")["finished"] ?? false ? 0 : 1);'; then
    php flute migrate
else
    log "site is not installed yet: migrations are left to the install wizard"
fi

if [ "$changed" = 1 ]; then
    php flute cache:clear
    php flute optimize

    mkdir -p "$STATE"
    rm -rf "$STATE/config"
    cp -R "$RELEASE/config" "$STATE/config"
    cp "$RELEASE/files" "$STATE/files"
    cp "$RELEASE/id" "$STATE/id"
    log "site is on release $(cut -c1-12 "$RELEASE/id")"
fi
