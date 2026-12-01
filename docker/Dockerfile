# syntax=docker/dockerfile:1.7
# -----------------------------------------------------------------------------
# Flute CMS — production Dockerfile (multi-stage)
#
#   base    : OS + PHP runtime + extensions + composer
#   vendor  : composer install --no-dev with BuildKit cache mount
#   runtime : application + optimized autoloader + healthcheck (nginx + php-fpm)
#             + a copy of the release files the compose stack mounts over
#   dev    : runtime + SPX profiler — development only
#
# Always build with an explicit --target: without one Docker builds the LAST
# stage of the file, not `runtime`.
# -----------------------------------------------------------------------------

ARG PHP_VERSION=8.3
ARG SERVERSIDEUP_TAG=${PHP_VERSION}-fpm-nginx

# -----------------------------------------------------------------------------
# Stage: base
# -----------------------------------------------------------------------------
FROM serversideup/php:${SERVERSIDEUP_TAG} AS base

USER root
WORKDIR /var/www/html

# FLUTE_DOCKER tells the site it runs from this image: its OPcache settings are deliberate, the advice to change them
# is not shown.
ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_NO_INTERACTION=1 \
    COMPOSER_MEMORY_LIMIT=-1 \
    COMPOSER_PROCESS_TIMEOUT=1800 \
    FLUTE_DOCKER=1

RUN install-php-extensions \
        @composer \
        bcmath \
        brotli \
        gd \
        gmp \
        intl \
        redis \
        opcache \
        apcu \
        pcntl \
        sockets \
    && rm -rf /tmp/* /var/lib/apt/lists/* /var/cache/apt/archives/*

# Paid modules of the old marketplace are ionCube-encoded. install-php-extensions fetches only the latest loader,
# unpinned and unchecked. The loader must be the first zend_extension: 00- sorts before every other ini.
RUN set -eu; \
    case "$(uname -m)" in \
        x86_64) arch=x86-64 sha256=739962bd012e77ee82bf01f77a9641f050e4be057f0a5d1a95fe59ce11fd62ba ;; \
        aarch64) arch=aarch64 sha256=b091974aa80a76bd798d71fd5209797d93749b0be13eaff978a3dbe0106b9e1f ;; \
        *) echo "No ionCube Loader for $(uname -m)" >&2; exit 1 ;; \
    esac; \
    curl -fsSL --retry 3 -o /tmp/ioncube.tar.gz \
        "https://downloads.ioncube.com/loader_downloads/ioncube_loaders_lin_${arch}_15.5.1.tar.gz"; \
    echo "$sha256  /tmp/ioncube.tar.gz" | sha256sum -c -; \
    tar -xzf /tmp/ioncube.tar.gz -C /tmp; \
    so=$(php -r 'echo "ioncube_loader_lin_", PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION, PHP_ZTS ? "_ts" : "", ".so";'); \
    install -m 0644 "/tmp/ioncube/$so" "$(php -r 'echo ini_get("extension_dir");')/ioncube_loader.so"; \
    rm -rf /tmp/*; \
    echo 'zend_extension=ioncube_loader.so' > "$PHP_INI_DIR/conf.d/00-ioncube.ini"; \
    php -v | grep -q 'ionCube PHP Loader'

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY docker/nginx/flute-brotli-copy.inc /etc/nginx/conf.d/flute-brotli-copy.inc
COPY docker/php/conf.d/zz-flute.ini /usr/local/etc/php/conf.d/zz-flute.ini
COPY docker/php/conf.d/zz-opcache.ini /usr/local/etc/php/conf.d/zz-opcache.ini
COPY docker/php/conf.d/zzz-ioncube.ini /usr/local/etc/php/conf.d/zzz-ioncube.ini

# -----------------------------------------------------------------------------
# Stage: vendor
# -----------------------------------------------------------------------------
FROM base AS vendor

WORKDIR /build

COPY composer.json composer.lock ./
# Module manifests participate in composer-merge-plugin; copy them so the lock
# stays valid without dragging the rest of the source into this layer.
COPY app/Modules ./app/Modules
# Vendored packages installed from the path repository in composer.json.
COPY packages ./packages

RUN --mount=type=cache,target=/tmp/composer-cache,sharing=locked \
    COMPOSER_CACHE_DIR=/tmp/composer-cache \
    composer install \
        --no-dev \
        --prefer-dist \
        --no-progress \
        --no-scripts \
        --no-autoloader

# -----------------------------------------------------------------------------
# Stage: runtime
# -----------------------------------------------------------------------------
FROM base AS runtime

ARG APP_VERSION=dev
ARG BUILD_DATE
ARG VCS_REF

LABEL org.opencontainers.image.title="Flute CMS" \
      org.opencontainers.image.description="Modular CMS for game server communities" \
      org.opencontainers.image.source="https://github.com/flute-cms/cms" \
      org.opencontainers.image.licenses="LicenseRef-PolyForm-Shield-1.0.0" \
      org.opencontainers.image.version="${APP_VERSION}" \
      org.opencontainers.image.revision="${VCS_REF}" \
      org.opencontainers.image.created="${BUILD_DATE}"

# A warm pool: the base image starts php-fpm processes on demand and lets them go after 10 s, so a visitor waits for one.
# PHP_OPCACHE_PRELOAD="" (a mounted source tree needs it) makes php-fpm read every class from disk again.
ENV APP_ENV=production \
    SSL_MODE=off \
    PHP_FPM_PM_CONTROL=dynamic \
    PHP_FPM_PM_MAX_CHILDREN=16 \
    PHP_FPM_PM_START_SERVERS=4 \
    PHP_FPM_PM_MIN_SPARE_SERVERS=2 \
    PHP_FPM_PM_MAX_SPARE_SERVERS=6 \
    PHP_FPM_PM_MAX_REQUESTS=1000 \
    PHP_OPCACHE_PRELOAD=/usr/local/share/flute/preload.php

# The site's user takes the uid and gid of whoever owns the checkout on the host (./install.sh writes them to
# .env), so files the site writes into the mounted folders stay editable there, and a `git pull` needs no sudo.
ARG PUID=33
ARG PGID=33
RUN set -eu; \
    [ "$PUID" != 0 ] && [ "$PGID" != 0 ] || { echo "PUID and PGID must not be 0: the site would run as root" >&2; exit 1; }; \
    docker-php-serversideup-set-id www-data "${PUID}:${PGID}"; \
    docker-php-serversideup-set-file-permissions --owner "${PUID}:${PGID}"

COPY --chmod=0755 docker/nginx/listen.sh /etc/entrypoint.d/20-flute-listen.sh
RUN install -d -o www-data -g www-data /etc/nginx/flute-listen.d

# The bundle directory moved between s6-overlay releases.
COPY docker/s6/flute-cron /etc/s6-overlay/s6-rc.d/flute-cron
RUN set -eu; \
    bundle=$(find /etc/s6-overlay -type d -path '*/user/contents.d' | head -n 1); \
    [ -n "$bundle" ]; \
    install -d /etc/s6-overlay/s6-rc.d/flute-cron/dependencies.d; \
    touch "$bundle/flute-cron" /etc/s6-overlay/s6-rc.d/flute-cron/dependencies.d/php-fpm

COPY --chown=www-data:www-data . /var/www/html
COPY --from=vendor --chown=www-data:www-data /build/vendor /var/www/html/vendor

# Neither --classmap-authoritative nor --apcu: modules are installed after the build and load through a PSR-4
# prefix added at runtime. An authoritative map never looks on disk, and the APCu loader keeps a class it once
# missed as missing until php-fpm restarts.
RUN printf '%s\n' 'ioncube.loader.encoded_paths = "/var/www/html/app/Modules"' >> "$PHP_INI_DIR/conf.d/zzz-ioncube.ini" \
    && composer dump-autoload --optimize --no-dev

# A class list php cannot link must fail the build, not the start of the site.
COPY docker/php/preload.php docker/php/preload-classes.txt /usr/local/share/flute/
RUN php -d opcache.enable_cli=1 -d opcache.preload=/usr/local/share/flute/preload.php \
        -d opcache.preload_user=www-data \
        -r 'exit(count(opcache_get_status()["preload_statistics"]["classes"] ?? []) > 1000 ? 0 : 1);'

# COPY has set the owner already. A recursive chown here would copy every icon and asset into a new layer.
RUN set -eux; \
    install -d -o www-data -g www-data \
        storage/app/cache \
        storage/app/cache_stale \
        storage/app/views \
        storage/app/translations \
        storage/logs \
        public/assets/img/cache \
        public/assets/css/cache \
        public/assets/js/cache \
        public/uploads; \
    find storage public/assets public/uploads -type d -exec chmod 0775 {} +

# The compose stack bind-mounts config/, i18n/, storage/ and app/Themes/ from the host over the image, so the
# files of this release in them would never reach a running site. Keep a copy outside the mounts for
# docker/scripts/release.sh; `id` changes whenever anything shipped in the image does.
COPY --chmod=0755 docker/scripts/release.sh /usr/local/bin/flute-release
# The release id comes out of a pipe: a command failing in the middle of it must fail the build.
SHELL ["/bin/bash", "-o", "pipefail", "-c"]
RUN set -eux; \
    release=/usr/local/share/flute/release; \
    mkdir -p "$release/tree/storage/app" "$release/tree/app/Themes"; \
    cp -R config "$release/config"; \
    cp -R i18n "$release/tree/i18n"; \
    cp -R storage/app/icons "$release/tree/storage/app/icons"; \
    cp -R app/Themes/standard "$release/tree/app/Themes/standard"; \
    ( cd "$release/tree" && find . -type f | LC_ALL=C sort > ../files ); \
    { \
        find . -path ./vendor -prune -o -path ./storage -prune -o -type f -print0; \
        find storage/app/icons -type f -print0; \
    } | LC_ALL=C sort -z | xargs -0 sha256sum | sha256sum | cut -d' ' -f1 > "$release/id"

EXPOSE 80 443

# Through PHP: a web server that answers while php-fpm cannot boot the application is not healthy.
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD curl -fsS --max-time 4 http://127.0.0.1/health/live || exit 1

USER www-data

# -----------------------------------------------------------------------------
# Stage: dev — runtime + SPX sampling profiler (development only, never prod)
#
# The default production target is `runtime`; the dev compose overlay builds
# this stage instead so SPX is available locally without bloating the prod image.
# -----------------------------------------------------------------------------
FROM runtime AS dev

USER root

RUN install-php-extensions spx \
    && rm -rf /tmp/* /var/lib/apt/lists/* /var/cache/apt/archives/*

COPY docker/php/conf.d/zzz-dev-spx.ini /usr/local/etc/php/conf.d/zzz-dev-spx.ini

# A development stack mounts the working tree: nothing baked into this image may be copied over it.
RUN rm -rf /usr/local/share/flute/release
ENV PHP_OPCACHE_PRELOAD=

USER www-data

# -----------------------------------------------------------------------------
# Last on purpose: a build without --target gets the production image.
# -----------------------------------------------------------------------------
FROM runtime
