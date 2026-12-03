#!/usr/bin/env bash
# =============================================================================
# Flute CMS — first Let's Encrypt certificate and HTTPS on (standalone mode)
#
# Run once the site answers on :80 at ACME_DOMAIN. Issues the certificate,
# adds docker/compose.tls.yaml to COMPOSE_FILE and the `ssl` profile to
# COMPOSE_PROFILES in .env, then restarts the stack: nginx serves :443 and the
# certbot sidecar renews the certificate from then on.
#
# Usage:
#   ./docker/scripts/ssl-issue.sh                      # uses ACME_DOMAIN/EMAIL from .env
#   ACME_DOMAIN=example.com ACME_EMAIL=a@b.c ./docker/scripts/ssl-issue.sh
# =============================================================================
set -Eeuo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT"

[[ -f .env ]] || { echo ".env not found — run ./install.sh first" >&2; exit 1; }

env_get() { sed -n "s/^${1}=//p" .env | tail -n 1; }

env_set() {
    if grep -q "^${1}=" .env; then
        sed -i.bak -E "s|^${1}=.*|${1}=${2}|" .env && rm -f .env.bak
    else
        printf '%s=%s\n' "$1" "$2" >> .env
    fi
}

DOMAIN="${ACME_DOMAIN:-$(env_get ACME_DOMAIN)}"
EMAIL="${ACME_EMAIL:-$(env_get ACME_EMAIL)}"
[[ -n "$DOMAIN" ]] || { echo "ACME_DOMAIN must be set in .env" >&2; exit 1; }
[[ -n "$EMAIL" ]] || { echo "ACME_EMAIL must be set in .env" >&2; exit 1; }

echo "Issuing certificate for ${DOMAIN} (contact: ${EMAIL})"

# The site runs as PGID's group, not root: the key has to be readable by that group, now and after every renewal.
share='chgrp -R "$PGID" /etc/letsencrypt/live /etc/letsencrypt/archive && chmod -R g+rX /etc/letsencrypt/live /etc/letsencrypt/archive'

docker compose run --rm --no-deps --entrypoint certbot certbot \
    certonly \
        --webroot \
        --webroot-path=/webroot \
        --email "$EMAIL" \
        --agree-tos --no-eff-email \
        --non-interactive \
        --keep-until-expiring \
        --deploy-hook "$share" \
        -d "$DOMAIN"
docker compose run --rm --no-deps --entrypoint sh certbot -c "$share"

files="$(env_get COMPOSE_FILE)"
if [[ -z "$files" ]]; then
    files=compose.yaml
    for f in compose.override.yaml compose.override.yml; do
        [[ -f "$f" ]] && { files+=":$f"; break; }
    done
fi
[[ ":$files:" == *":docker/compose.tls.yaml:"* ]] || env_set COMPOSE_FILE "${files}:docker/compose.tls.yaml"

profiles="$(env_get COMPOSE_PROFILES)"
[[ ",$profiles," == *",ssl,"* ]] || env_set COMPOSE_PROFILES "${profiles:+$profiles,}ssl"

docker compose up -d --remove-orphans

echo
echo "HTTPS is on: https://${DOMAIN}. Set the site address to https://${DOMAIN} in the admin settings."
