#!/usr/bin/env bash
# =============================================================================
# Flute CMS — production installer
#
# First-time setup of a Flute CMS Docker stack:
#   * preflight: docker, docker compose v2
#   * sectioned wizard: deployment mode, public URL, domain, ports, profiles
#   * generates strong passwords + .env (chmod 0600)
#   * builds image, brings stack up with chosen profiles
#   * waits for healthy, surfaces credentials needed for the web wizard
#
# Re-runnable. Existing .env is preserved unless you confirm overwrite.
# Explicit CLI flags (--no-redis, --proxy, --standalone) override the kept .env.
#
# Usage:
#   ./install.sh                       # interactive wizard
#   ./install.sh --yes                 # accept defaults non-interactively
#   ./install.sh --no-redis            # skip Redis container (use file cache)
#   ./install.sh --proxy               # behind external reverse proxy
#   ./install.sh --standalone          # publish ports on this host
#   ./install.sh --domain example.com  # preset the public hostname
#   ./install.sh --port 8080           # preset the host HTTP port
#   ./install.sh --help
# =============================================================================

set -Eeuo pipefail

# ---------------------------------------------------------------------------
# Colour / glyph palette
# ---------------------------------------------------------------------------
if [[ -t 1 ]] && command -v tput >/dev/null 2>&1 && [[ $(tput colors 2>/dev/null || echo 0) -ge 8 ]]; then
    C_RESET=$'\033[0m'      C_BOLD=$'\033[1m'    C_DIM=$'\033[2m'
    C_RED=$'\033[38;5;203m' C_GRN=$'\033[38;5;114m' C_YLW=$'\033[38;5;221m'
    C_CYN=$'\033[38;5;81m'  C_MGN=$'\033[38;5;176m'
    C_GRY=$'\033[38;5;244m' C_FG=$'\033[38;5;253m'
else
    C_RESET="" C_BOLD="" C_DIM="" C_RED="" C_GRN="" C_YLW=""
    C_CYN="" C_MGN="" C_GRY="" C_FG=""
fi

# Unicode glyphs — fall back to ASCII on dumb terminals.
if [[ "${TERM:-}" == "dumb" ]] || ! locale charmap 2>/dev/null | grep -qiE 'utf-?8'; then
    G_OK='*' G_ERR='x' G_WARN='!' G_INFO='>' G_BOX_H='-' G_BOX_V='|'
    G_TL='+' G_TR='+' G_BL='+' G_BR='+' G_DOT='.'
else
    G_OK='✓' G_ERR='✗' G_WARN='▲' G_INFO='›' G_BOX_H='─' G_BOX_V='│'
    G_TL='╭' G_TR='╮' G_BL='╰' G_BR='╯' G_DOT='•'
fi

STEP_NUM=0

# ---------------------------------------------------------------------------
# Output primitives
# ---------------------------------------------------------------------------
strip_ansi() { sed -E 's/\x1B\[[0-9;]*[a-zA-Z]//g'; }

visible_len() {
    local s; s="$(printf '%s' "$1" | strip_ansi)"
    printf '%d' "${#s}"
}

hr() {
    local cols="${COLUMNS:-$(tput cols 2>/dev/null || echo 80)}"
    local ch="${1:-$G_BOX_H}"
    printf '%s' "${C_GRY}"
    local i; for ((i=0; i<cols; i++)); do printf '%s' "$ch"; done
    printf '%s\n' "${C_RESET}"
}

log()     { printf '  %s%s%s %s\n' "$C_GRY" "$G_DOT" "$C_RESET" "$*" >&2; }
ok()      { printf '  %s%s%s %s\n' "$C_GRN" "$G_OK" "$C_RESET" "$*" >&2; }
warn()    { printf '  %s%s%s %s\n' "$C_YLW" "$G_WARN" "$C_RESET" "$*" >&2; }
err()     { printf '  %s%s%s %s\n' "$C_RED" "$G_ERR" "$C_RESET" "$*" >&2; }
die()     { err "$*"; exit 1; }
kv()      { printf '     %s%-14s%s %s%s%s\n' "$C_GRY" "$1" "$C_RESET" "$C_FG" "$2" "$C_RESET" >&2; }

step() {
    STEP_NUM=$((STEP_NUM + 1))
    printf '\n'
    # Step number only — total varies (proxy / cert / cloudflare / systemd are opt-in).
    printf '%s%s%s %s[%02d]%s %s%s%s\n' \
        "$C_CYN" "$G_INFO" "$C_RESET" \
        "$C_DIM" "$STEP_NUM" "$C_RESET" \
        "$C_BOLD" "$1" "$C_RESET" >&2
    if [[ -n "${2:-}" ]]; then
        printf '       %s%s%s\n' "$C_GRY" "$2" "$C_RESET" >&2
    fi
    printf '\n'
}

# Print a section box with a title and optional subtitle.
section_box() {
    local title="$1" subtitle="${2:-}"
    local cols=${COLUMNS:-$(tput cols 2>/dev/null || echo 80)}
    local width=$(( cols < 78 ? cols : 78 ))
    local i line vl

    printf '%s%s' "$C_CYN" "$G_TL"
    for ((i=0; i<width-2; i++)); do printf '%s' "$G_BOX_H"; done
    printf '%s%s\n' "$G_TR" "$C_RESET"

    line=" $C_BOLD$title$C_RESET"
    vl=$(visible_len "$line")
    printf '%s%s%s%s%*s%s%s%s\n' "$C_CYN" "$G_BOX_V" "$C_RESET" "$line" \
        $(( width - 2 - vl )) "" "$C_CYN" "$G_BOX_V" "$C_RESET"

    if [[ -n "$subtitle" ]]; then
        line=" $C_DIM$subtitle$C_RESET"
        vl=$(visible_len "$line")
        printf '%s%s%s%s%*s%s%s%s\n' "$C_CYN" "$G_BOX_V" "$C_RESET" "$line" \
            $(( width - 2 - vl )) "" "$C_CYN" "$G_BOX_V" "$C_RESET"
    fi

    printf '%s%s' "$C_CYN" "$G_BL"
    for ((i=0; i<width-2; i++)); do printf '%s' "$G_BOX_H"; done
    printf '%s%s\n' "$G_BR" "$C_RESET"
}

# Print a centered banner with the Flute wordmark.
banner() {
    local cols=${COLUMNS:-$(tput cols 2>/dev/null || echo 80)}
    [[ $cols -lt 80 ]] && cols=80
    printf '\n'
    printf '%s' "$C_CYN"
    cat <<'ART'
   ███████╗██╗     ██╗   ██╗████████╗███████╗
   ██╔════╝██║     ██║   ██║╚══██╔══╝██╔════╝
   █████╗  ██║     ██║   ██║   ██║   █████╗
   ██╔══╝  ██║     ██║   ██║   ██║   ██╔══╝
   ██║     ███████╗╚██████╔╝   ██║   ███████╗
   ╚═╝     ╚══════╝ ╚═════╝    ╚═╝   ╚══════╝
ART
    printf '%s\n' "$C_RESET"
    printf '   %sCMS — production installer%s   %sv1%s\n\n' \
        "$C_BOLD" "$C_RESET" "$C_DIM" "$C_RESET"
}

# ---------------------------------------------------------------------------
# Spinner
# ---------------------------------------------------------------------------
SPINNER_PID=""
spinner_start() {
    if [[ ! -t 2 ]]; then
        # No TTY → just print the message once so non-interactive logs show progress.
        log "$*"
        return 0
    fi
    local msg="$*"
    {
        local frames='⠋⠙⠹⠸⠼⠴⠦⠧⠇⠏'
        local i=0
        printf '\033[?25l' >&2
        while :; do
            local frame="${frames:$((i % ${#frames})):1}"
            printf '\r  %s%s%s %s' "$C_CYN" "$frame" "$C_RESET" "$msg" >&2
            i=$((i + 1))
            sleep 0.08
        done
    } &
    SPINNER_PID=$!
    disown "$SPINNER_PID" 2>/dev/null || true
}

spinner_stop() {
    [[ -n "$SPINNER_PID" ]] || return 0
    kill "$SPINNER_PID" 2>/dev/null || true
    wait "$SPINNER_PID" 2>/dev/null || true
    SPINNER_PID=""
    # Restore cursor and clear line.
    printf '\r\033[K\033[?25h' >&2
}

cleanup() {
    spinner_stop || true
    [[ -t 2 ]] && printf '\033[?25h' >&2 || true
}
trap cleanup EXIT
trap 'spinner_stop; err "Installer aborted on line $LINENO (exit $?)"; exit 1' ERR

# ---------------------------------------------------------------------------
# Args
# ---------------------------------------------------------------------------
ASSUME_YES=0
USE_REDIS=1
MODE=""
PRESET_DOMAIN=""
PRESET_PORT=""
SYSTEMD_UNIT=0
ACTION="install"

print_help() {
    cat <<'HELP'
Flute CMS installer

  ./install.sh [options]
  ./install.sh --doctor      Run diagnostics on an existing deployment.
  ./install.sh --reset       Regenerate secrets (DB/Redis) and re-up the stack.
  ./install.sh --uninstall   Stop containers, drop volumes, remove .env/snippets.

Options:
  -y, --yes              Accept defaults, no prompts (non-interactive).
      --no-redis         Skip the Redis container (use file cache instead).
      --proxy            Configure for deployment behind a reverse proxy.
      --standalone       Publish ports on this host (default if --proxy not set).
      --domain HOST      Preset the public hostname.
      --port N           Preset the host HTTP port (standalone mode only).
      --systemd          Generate (and optionally install) a flute.service unit.
  -h, --help             Show this help.

Re-runs keep an existing .env unless you confirm overwrite, but explicit CLI
flags always override profile/cache/port/domain settings.
HELP
}

while [[ $# -gt 0 ]]; do
    case "$1" in
        -y|--yes) ASSUME_YES=1 ;;
        --no-redis) USE_REDIS=0; NO_REDIS_FLAG=1 ;;
        --proxy) MODE="proxy" ;;
        --standalone) MODE="standalone" ;;
        --domain) shift; PRESET_DOMAIN="${1:?--domain requires a value}" ;;
        --port)   shift; PRESET_PORT="${1:?--port requires a value}" ;;
        --systemd) SYSTEMD_UNIT=1 ;;
        --doctor)     ACTION="doctor" ;;
        --reset)      ACTION="reset" ;;
        --uninstall)  ACTION="uninstall" ;;
        -h|--help) print_help; exit 0 ;;
        *) die "Unknown option: $1 (try --help)" ;;
    esac
    shift
done

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" >/dev/null 2>&1 && pwd)"
cd "$SCRIPT_DIR"

ENV_FILE=".env"
LOCK_FILE=".flute-install.lock"
# Answered by the application once it has booted, reached the database and can
# write to storage/; a site the web installer has not finished redirects instead.
HEALTH_PATH="/health/app"

env_get() {
    [[ -f "$ENV_FILE" ]] && sed -n "s/^${1}=//p" "$ENV_FILE" | tail -n 1
    return 0
}

# Volumes and containers carry the project name of .env: another Flute stack on the host keeps its own.
PROJECT="$(env_get COMPOSE_PROJECT_NAME)"
PROJECT="${PROJECT:-flute}"
DB_VOLUME="${PROJECT}_db_data"
VOLUMES=("${PROJECT}_db_data" "${PROJECT}_redis_data" "${PROJECT}_letsencrypt")

# The site runs under the ids of whoever owns this checkout, so `git pull` and edits on the host need no sudo.
# A checkout owned by root would make the site root: the image's www-data (33) stays then.
host_ids() {
    local uid gid
    uid="$(stat -c '%u' . 2>/dev/null || stat -f '%u' .)"
    gid="$(stat -c '%g' . 2>/dev/null || stat -f '%g' .)"
    if [[ "$uid" == 0 || "$gid" == 0 ]]; then uid=33; gid=33; fi
    printf '%s %s\n' "$uid" "$gid"
}

env_set() {
    # env_set <KEY> <value> — the value must not contain '|', '&' or '\'.
    if grep -q "^${1}=" "$ENV_FILE"; then
        sed -i.bak -E "s|^${1}=.*|${1}=${2}|" "$ENV_FILE"
        rm -f "${ENV_FILE}.bak"
    else
        printf '%s=%s\n' "$1" "$2" >> "$ENV_FILE"
    fi
}

run_logged() {
    # run_logged "<what failed>" <command…> — output is kept only when the command fails.
    local what="$1" log; shift
    log="$(mktemp "${TMPDIR:-/tmp}/flute-install.XXXXXX")"
    if "$@" >"$log" 2>&1; then
        rm -f "$log"
        return 0
    fi
    spinner_stop
    err "${what} — last 30 lines (full log: ${log}):"
    tail -n 30 "$log" >&2
    return 1
}

# ---------------------------------------------------------------------------
# Prompts
# ---------------------------------------------------------------------------
ask() {
    # ask "<prompt>" [default] -> sets REPLY
    local prompt="$1" default="${2:-}" answer
    if [[ "$ASSUME_YES" == "1" ]]; then
        REPLY="$default"
        return 0
    fi
    if [[ -n "$default" ]]; then
        printf '  %s%s%s %s %s[%s]%s ' "$C_MGN" '?' "$C_RESET" "$prompt" "$C_DIM" "$default" "$C_RESET" >&2
    else
        printf '  %s%s%s %s ' "$C_MGN" '?' "$C_RESET" "$prompt" >&2
    fi
    read -r answer || true
    REPLY="${answer:-$default}"
    return 0
}

ask_validated() {
    # ask_validated "<prompt>" <default> <regex> "<error msg>"
    local prompt="$1" default="$2" pattern="$3" msg="$4"
    while :; do
        ask "$prompt" "$default"
        if [[ "$REPLY" =~ $pattern ]]; then
            return 0
        fi
        warn "$msg"
    done
}

confirm() {
    # confirm "<prompt>" [Y|N]
    local prompt="$1" default="${2:-Y}" yn
    if [[ "$ASSUME_YES" == "1" ]]; then
        [[ "$default" =~ ^[Yy]$ ]] && return 0 || return 1
    fi
    local hint
    case "$default" in
        Y|y) hint="${C_DIM}[Y/n]${C_RESET}" ;;
        *)   hint="${C_DIM}[y/N]${C_RESET}" ;;
    esac
    printf '  %s%s%s %s %s ' "$C_MGN" '?' "$C_RESET" "$prompt" "$hint" >&2
    read -r yn || true
    yn="${yn:-$default}"
    [[ "$yn" =~ ^[Yy]$ ]]
}

choose() {
    # choose <varname> "<prompt>" <default-index> opt1 opt2 … — sets the variable to the first word of the option.
    local var="$1" prompt="$2" default="$3"; shift 3
    local options=("$@") i sel
    if [[ "$ASSUME_YES" == "1" ]]; then
        printf -v "$var" '%s' "${options[$default]%% *}"
        return 0
    fi
    printf '  %s%s%s %s\n' "$C_MGN" '?' "$C_RESET" "$prompt" >&2
    for i in "${!options[@]}"; do
        printf '       %s%d)%s %s\n' "$C_CYN" $((i+1)) "$C_RESET" "${options[$i]}" >&2
    done
    while :; do
        printf '  %s>%s choose %s[%d]%s ' "$C_MGN" "$C_RESET" "$C_DIM" $((default+1)) "$C_RESET" >&2
        read -r sel || true
        sel="${sel:-$((default+1))}"
        if [[ "$sel" =~ ^[0-9]+$ ]] && (( sel >= 1 && sel <= ${#options[@]} )); then
            printf -v "$var" '%s' "${options[$((sel-1))]%% *}"
            return 0
        fi
        warn "Pick a number between 1 and ${#options[@]}."
    done
}

# ---------------------------------------------------------------------------
# Preflight
# ---------------------------------------------------------------------------
require_cmd() { command -v "$1" >/dev/null 2>&1 || die "Missing required command: $1"; }

detect_compose() {
    if docker compose version >/dev/null 2>&1; then
        COMPOSE=(docker compose)
    elif command -v docker-compose >/dev/null 2>&1; then
        warn "docker-compose v1 detected — please upgrade to Docker Compose v2."
        COMPOSE=(docker-compose)
    else
        die "Docker Compose not found. Install Docker Engine ≥ 24 with the compose plugin."
    fi
}

preflight() {
    step "Preflight" "Verifying Docker and required tools"
    require_cmd docker
    require_cmd openssl
    detect_compose

    if ! docker info >/dev/null 2>&1; then
        die "Docker daemon is not reachable. Start Docker and retry."
    fi
    kv "docker"   "$(docker --version | sed 's/^Docker version //')"
    kv "compose"  "$("${COMPOSE[@]}" version --short 2>/dev/null || echo unknown)"
    kv "openssl"  "$(openssl version | awk '{print $1, $2}')"
}

# ---------------------------------------------------------------------------
# Wizard steps
# ---------------------------------------------------------------------------
choose_mode() {
    step "Deployment mode" "Where will Flute be reachable from?"

    if [[ -n "$MODE" ]]; then
        kv "mode" "$MODE"
        return 0
    fi

    local pick
    choose pick \
        "Choose how the container is exposed:" 0 \
        "standalone — container publishes :80/:443 on this host" \
        "proxy      — front the container with Traefik/Caddy/Cloudflare"
    MODE="$pick"
    kv "mode" "$MODE"
}

choose_redis() {
    step "Cache backend" "Redis (recommended) or filesystem fallback"

    if [[ "${NO_REDIS_FLAG:-0}" == "1" ]]; then
        USE_REDIS=0
        kv "cache" "file (from --no-redis)"
        return 0
    fi
    if [[ "$ASSUME_YES" == "1" ]]; then
        kv "cache" "redis (default)"
        return 0
    fi
    if confirm "Run Redis for cache + sessions?" "Y"; then
        USE_REDIS=1
        kv "cache" "redis"
    else
        USE_REDIS=0
        kv "cache" "file"
    fi
}

collect_config() {
    step "Hostname & ports" "Public address Flute will be served at"

    # A re-run offers the hostname of the install it finds.
    local default_domain default_port
    default_domain="${PRESET_DOMAIN:-$(env_get ACME_DOMAIN)}"
    if [[ "$MODE" == "proxy" ]]; then
        default_domain="${default_domain:-flute.example.com}"
        default_port="80"
    else
        default_domain="${default_domain:-localhost}"
        # If conflict_detection found :80 busy, suggest the alternate.
        default_port="${PRESET_PORT:-${SUGGEST_ALT_PORT:-80}}"
    fi

    if [[ -n "$PRESET_DOMAIN" ]]; then
        APP_HOST="$PRESET_DOMAIN"
    else
        ask_validated "Public domain or hostname (no scheme, no path)" \
            "$default_domain" \
            '^([A-Za-z0-9]([-A-Za-z0-9]*[A-Za-z0-9])?\.)*[A-Za-z0-9]([-A-Za-z0-9]*[A-Za-z0-9])?(:[0-9]+)?$' \
            "That doesn't look like a hostname (use e.g. example.com or localhost)."
        APP_HOST="$REPLY"
    fi

    if [[ "$MODE" == "proxy" ]]; then
        APP_URL="https://${APP_HOST}"
    else
        APP_URL="http://${APP_HOST}"
    fi
    if ! confirm "Public URL will be: ${C_CYN}${APP_URL}${C_RESET} — keep it?" "Y"; then
        ask "Override URL" "$APP_URL"
        APP_URL="$REPLY"
    fi

    HTTP_PORT="80"
    if [[ "$MODE" == "standalone" ]]; then
        if [[ -n "$PRESET_PORT" ]]; then
            HTTP_PORT="$PRESET_PORT"
        else
            ask_validated "Host HTTP port to publish" "$default_port" \
                '^[0-9]{1,5}$' "Port must be a number."
            HTTP_PORT="$REPLY"
        fi
        if (( HTTP_PORT < 1 || HTTP_PORT > 65535 )); then
            die "Port out of range: $HTTP_PORT"
        fi
    fi

    CACHE_DRIVER="redis"; [[ "$USE_REDIS" == "0" ]] && CACHE_DRIVER="file"

    kv "domain"   "$APP_HOST"
    kv "url"      "$APP_URL"
    kv "port"     "$HTTP_PORT"
    kv "cache"    "$CACHE_DRIVER"
}

# ---------------------------------------------------------------------------
# Secret generation
# ---------------------------------------------------------------------------
gen_secret() {
    openssl rand -base64 32 | tr -d '\n=+/' | cut -c1-32
}

write_env() {
    local http_port="$1" cache_driver="$2" \
          db_pass="$3" db_root="$4" redis_pass="$5" profiles="$6" \
          app_host="$7" compose_file="$8" https_port="$9"

    local puid pgid
    read -r puid pgid < <(host_ids)

    cat > "$ENV_FILE" <<EOF
# Generated by install.sh on $(date -u +%Y-%m-%dT%H:%M:%SZ)
# DO NOT commit — contains secrets.

COMPOSE_PROJECT_NAME=${PROJECT}
# Every \`docker compose\` call in this directory reads exactly these files; an
# override file is loaded only when it is listed here. ./install.sh rewrites the
# line on each run and keeps overlays added by hand.
COMPOSE_FILE=${compose_file}
COMPOSE_PROFILES=${profiles}
FLUTE_IMAGE=flute-cms:local
APP_VERSION=local
PHP_VERSION=8.3
# The owner of this checkout: the site runs under these ids. Rebuild after a change.
PUID=${puid}
PGID=${pgid}

# Saved settings live outside the git-tracked ./config, so \`git pull\` never trips over them.
FLUTE_CONFIG_DIR=./storage/config

APP_ENV=production
PHP_MEMORY_LIMIT=256M

HTTP_PORT=${http_port}
HTTPS_PORT=${https_port}

MYSQL_DATABASE=flute
MYSQL_USER=flute
MYSQL_PASSWORD=${db_pass}
MYSQL_ROOT_PASSWORD=${db_root}

REDIS_HOST=redis
REDIS_PASSWORD=${redis_pass}
REDIS_MAXMEMORY=256mb
CACHE_DRIVER=${cache_driver}

APP_CPUS=2.0
APP_MEMORY=1G
APP_PROCESSES=16
DB_CPUS=2.0
DB_MEMORY=1G
DB_INNODB_BUFFER=256M

BACKUP_INTERVAL_HOURS=24
BACKUP_RETENTION_DAYS=7

ACME_EMAIL=admin@${app_host}
ACME_DOMAIN=${app_host}

PROXY_NETWORK=web
EOF
    chmod 600 "$ENV_FILE"
}

# Apply CLI flag overrides on top of an existing .env (keeps user secrets).
patch_env_overrides() {
    [[ -f "$ENV_FILE" ]] || return 0
    local changed=0
    if [[ "${NO_REDIS_FLAG:-0}" == "1" ]]; then
        sed -i.bak -E \
            's/^CACHE_DRIVER=.*/CACHE_DRIVER=file/; s/^COMPOSE_PROFILES=cache.*/COMPOSE_PROFILES=/' \
            "$ENV_FILE"
        rm -f "${ENV_FILE}.bak"
        changed=1
    fi
    if [[ -n "$PRESET_DOMAIN" ]]; then
        env_set ACME_DOMAIN "$PRESET_DOMAIN"
        changed=1
    fi
    if [[ -n "$PRESET_PORT" ]]; then
        env_set HTTP_PORT "$PRESET_PORT"
        changed=1
    fi
    if (( changed )); then ok "Applied CLI overrides to existing .env"; fi
}

ensure_env() {
    step "Configuration" "Persist settings + generate secrets"

    local compose_file; compose_file="$(compose_files)"

    if [[ -f "$ENV_FILE" ]]; then
        warn "$ENV_FILE already exists"
        if confirm "Overwrite (secrets regenerated, backup kept)?" "N"; then
            cp "$ENV_FILE" "${ENV_FILE}.bak.$(date +%s)"
            ok "Backup saved as ${ENV_FILE}.bak.*"
        else
            log "Keeping existing $ENV_FILE."
            patch_env_overrides
            env_set COMPOSE_FILE "$compose_file"
            if [[ -z "$(env_get PUID)" ]]; then
                local puid pgid
                read -r puid pgid < <(host_ids)
                env_set PUID "$puid"
                env_set PGID "$pgid"
                ok "Site files will belong to uid ${puid}, gid ${pgid} (the owner of this checkout)"
            fi
            return 0
        fi
    fi

    local db_pass db_root redis_pass profiles
    db_pass="$(gen_secret)"
    db_root="$(gen_secret)"
    redis_pass="$(gen_secret)"
    profiles=""
    [[ "$USE_REDIS" == "1" ]] && profiles="cache"

    write_env "$HTTP_PORT" "$CACHE_DRIVER" \
              "$db_pass" "$db_root" "$redis_pass" "$profiles" "$APP_HOST" "$compose_file" "${HTTPS_PORT:-443}"
    ok ".env written ($(wc -l < "$ENV_FILE") lines, mode 0600)"
}

# ---------------------------------------------------------------------------
# Compose orchestration
# ---------------------------------------------------------------------------
ensure_proxy_network() {
    [[ "$MODE" == "proxy" ]] || return 0
    local net="${PROXY_NETWORK:-web}"
    if ! docker network inspect "$net" >/dev/null 2>&1; then
        docker network create "$net" >/dev/null
        ok "Proxy network created: ${C_CYN}${net}${C_RESET}"
    else
        ok "Proxy network already exists: ${C_CYN}${net}${C_RESET}"
    fi
}

compose_files() {
    # The stack's compose files as a COMPOSE_FILE value. It lives in .env, so the
    # installer, the systemd unit and a plain `docker compose` all read one list.
    #
    # Installs made before the docker/ reshuffle still have the old filenames on
    # disk. Fall back to them so an existing deployment keeps starting the stack
    # it already runs instead of failing on a missing file.
    local base=compose.yaml
    [[ -f "$base" ]] || base=docker-compose.yml

    local proxy=docker/compose.proxy.yaml
    [[ -f "$proxy" ]] || proxy=docker-compose.proxy.yml

    local list="$base" f

    # Overlays added to COMPOSE_FILE by hand stay, ahead of the ones managed here.
    local IFS=:
    for f in $(env_get COMPOSE_FILE); do
        case "$f" in
            "$base"|"$proxy"|*compose.certs.y*|*compose.override.y*) ;;
            *) [[ -f "$f" ]] && list+=":$f" ;;
        esac
    done

    [[ "$MODE" == "proxy" ]] && list+=":$proxy"

    for f in compose.certs.yaml docker-compose.certs.yml; do
        [[ -f "$f" ]] && { list+=":$f"; break; }
    done

    # Compose stops looking for an override on its own once COMPOSE_FILE is set.
    for f in compose.override.yaml compose.override.yml docker-compose.override.yaml docker-compose.override.yml; do
        [[ -f "$f" ]] && { list+=":$f"; break; }
    done

    printf '%s\n' "$list"
}

build_and_up() {
    step "Build & launch" "First build can take several minutes"

    ensure_proxy_network

    spinner_start "Building production image…"
    run_logged "Build failed" env DOCKER_BUILDKIT=1 "${COMPOSE[@]}" build php || exit 1
    spinner_stop
    ok "Image built"

    spinner_start "Starting stack…"
    run_logged "Compose up failed" "${COMPOSE[@]}" up -d --remove-orphans \
        || die "The stack did not start. If the release step failed, its log says why: ${COMPOSE[*]} logs release"
    spinner_stop
    ok "Stack started"
}

# Asked from inside the container: proxy mode publishes no port on the host.
app_answers() {
    "${COMPOSE[@]}" exec -T php curl -fsS -o /dev/null --max-time 4 \
        "http://127.0.0.1${HEALTH_PATH}" </dev/null >/dev/null 2>&1
}

wait_for_healthy() {
    step "Healthcheck" "Waiting for the application to answer"

    spinner_start "Requesting ${HEALTH_PATH}…"
    local deadline=$((SECONDS + 180))
    until app_answers; do
        if (( SECONDS >= deadline )); then
            spinner_stop
            err "The application did not answer on ${HEALTH_PATH} within 3 minutes. Last log lines:"
            "${COMPOSE[@]}" logs --tail=30 php >&2 || true
            return 1
        fi
        sleep 2
    done
    spinner_stop
    ok "app is healthy"
}

maybe_redis_fallback() {
    [[ "$USE_REDIS" == "1" ]] || return 0
    local cid status
    cid="$("${COMPOSE[@]}" ps -q redis 2>/dev/null | head -1 || true)"
    if [[ -z "$cid" ]]; then return 0; fi

    spinner_start "Confirming Redis is healthy…"
    local deadline=$((SECONDS + 30))
    while (( SECONDS < deadline )); do
        status="$(docker inspect --format '{{.State.Health.Status}}' "$cid" 2>/dev/null || echo unknown)"
        if [[ "$status" == "healthy" ]]; then spinner_stop; ok "redis healthy"; return 0; fi
        [[ "$status" == "unhealthy" ]] && break
        sleep 2
    done
    spinner_stop

    warn "Redis did not become healthy (status: $status)"
    if confirm "Disable Redis and fall back to file cache?" "Y"; then
        sed -i.bak -E \
            's/^CACHE_DRIVER=.*/CACHE_DRIVER=file/; s/^COMPOSE_PROFILES=cache.*/COMPOSE_PROFILES=/' \
            "$ENV_FILE"
        rm -f "${ENV_FILE}.bak"
        "${COMPOSE[@]}" stop redis >/dev/null 2>&1 || true
        "${COMPOSE[@]}" rm -f redis >/dev/null 2>&1 || true
        # No service names: every service that read CACHE_DRIVER is recreated.
        "${COMPOSE[@]}" up -d >/dev/null 2>&1 || true
        USE_REDIS=0
        ok "Switched to file cache and removed redis container"
    fi
}

# ---------------------------------------------------------------------------
# Summary card
# ---------------------------------------------------------------------------
print_summary() {
    local db_user db_pass db_name compose_inline
    db_user="$(env_get MYSQL_USER)"
    db_pass="$(env_get MYSQL_PASSWORD)"
    db_name="$(env_get MYSQL_DATABASE)"
    compose_inline="${COMPOSE[*]}"

    printf '\n'
    section_box "Flute CMS is live" "Open the URL below to finish the web installer"

    printf '\n'
    kv "URL"          "${C_CYN}${APP_URL}${C_RESET}"
    kv ".env"         "$(pwd)/$ENV_FILE  ${C_DIM}(chmod 0600 — keep secret)${C_RESET}"
    kv "logs"         "$compose_inline logs -f php"
    kv "shell"        "$compose_inline exec php sh"
    kv "CLI"          "$compose_inline exec php php flute <cmd>"

    printf '\n  %s%sDatabase credentials for the web wizard:%s\n' "$C_BOLD" "$C_FG" "$C_RESET"
    kv "host"     "db ${C_DIM}(container name on the 'flute' network)${C_RESET}"
    kv "port"     "3306"
    kv "database" "$db_name"
    kv "username" "$db_user"
    kv "password" "${C_CYN}${db_pass}${C_RESET}"

    printf '\n  %sNext steps:%s\n' "$C_BOLD" "$C_RESET"
    printf '     %s1.%s Open the URL, paste the credentials above into the wizard form.\n' \
        "$C_CYN" "$C_RESET"
    printf '     %s2.%s Toggle profiles in .env  %s(COMPOSE_PROFILES=cache,backup,ssl)%s\n' \
        "$C_CYN" "$C_RESET" "$C_DIM" "$C_RESET"
    if [[ "$MODE" == "standalone" ]]; then
        printf '     %s3.%s Issue TLS:  %s./docker/scripts/ssl-issue.sh%s\n' \
            "$C_CYN" "$C_RESET" "$C_BOLD" "$C_RESET"
    else
        printf '     %s3.%s Point your reverse proxy at %s%s-app%s on the %s%s%s network.\n' \
            "$C_CYN" "$C_RESET" "$C_BOLD" "$PROJECT" "$C_RESET" "$C_CYN" "${PROXY_NETWORK:-web}" "$C_RESET"
        printf '        %sReady-to-paste templates:%s docker/snippets/{Caddyfile,traefik.labels.yml}\n' \
            "$C_DIM" "$C_RESET"
    fi
    if [[ "${CLOUDFLARE_ACTIVE:-0}" == "1" ]]; then
        printf '     %s4.%s Cloudflare detected — %sinclude docker/snippets/cloudflare.conf%s in your server { }\n' \
            "$C_CYN" "$C_RESET" "$C_BOLD" "$C_RESET"
    fi
    printf '\n'

    date -u +%Y-%m-%dT%H:%M:%SZ > "$LOCK_FILE"
}

# ---------------------------------------------------------------------------
# Environment scenarios — port / webserver / DNS / certs / prior install
# ---------------------------------------------------------------------------
port_in_use() {
    # port_in_use <port>  → 0 if bound on host, 1 otherwise
    local p="$1"
    if command -v ss >/dev/null 2>&1; then
        ss -ltnH 2>/dev/null | awk '{print $4}' | grep -Eq "(^|:)${p}$"
    elif command -v netstat >/dev/null 2>&1; then
        netstat -ltn 2>/dev/null | awk '{print $4}' | grep -Eq "(^|:)${p}$"
    else
        # Fallback — try to bind via bash /dev/tcp. Non-portable on macOS.
        ! (exec 3<>"/dev/tcp/127.0.0.1/${p}") 2>/dev/null && return 1
        return 0
    fi
}

detect_host_webserver() {
    # Echoes the name of any host webserver listening on :80 — empty otherwise.
    local cands=(nginx apache2 httpd caddy lighttpd haproxy traefik)
    if command -v systemctl >/dev/null 2>&1; then
        local s
        for s in "${cands[@]}"; do
            if systemctl is-active --quiet "$s" 2>/dev/null; then
                printf '%s' "$s"; return 0
            fi
        done
    fi
    if command -v pgrep >/dev/null 2>&1; then
        local s
        for s in "${cands[@]}"; do
            if pgrep -x "$s" >/dev/null 2>&1; then
                printf '%s' "$s"; return 0
            fi
        done
    fi
    printf ''
}

detect_distro() {
    # Echoes the package manager + install hint for Docker on this host.
    if [[ -r /etc/os-release ]]; then
        # shellcheck disable=SC1091
        . /etc/os-release
        case "${ID:-}" in
            ubuntu|debian)  printf 'apt   — https://docs.docker.com/engine/install/%s/' "$ID" ;;
            fedora|rhel|centos|rocky|almalinux) printf 'dnf   — https://docs.docker.com/engine/install/%s/' "$ID" ;;
            arch|manjaro)   printf 'pacman — sudo pacman -S docker docker-compose' ;;
            opensuse*|sles) printf 'zypper — sudo zypper install docker docker-compose' ;;
            alpine)         printf 'apk   — sudo apk add docker docker-compose' ;;
            *)              printf 'generic — https://docs.docker.com/engine/install/' ;;
        esac
        return 0
    fi
    case "$(uname -s)" in
        Darwin)   printf 'brew  — brew install --cask docker' ;;
        MINGW*|MSYS*|CYGWIN*) printf 'windows — https://docs.docker.com/desktop/install/windows-install/' ;;
        *)        printf 'unknown OS' ;;
    esac
}

host_preflight() {
    step "Host check" "Disk, memory, OS — Ghost-CLI-style sanity check"

    # OS / distro
    local distro_hint
    distro_hint="$(detect_distro)"
    kv "os" "$(uname -srm)"
    kv "pkg" "$distro_hint"

    # Disk free on PWD partition (≥5 GB required for build + image).
    if command -v df >/dev/null 2>&1; then
        local avail_kb avail_gb
        avail_kb="$(df -Pk . | awk 'NR==2 {print $4}')"
        if [[ -n "$avail_kb" ]]; then
            avail_gb=$(( avail_kb / 1024 / 1024 ))
            kv "disk" "${avail_gb} GB free on $(pwd)"
            if (( avail_gb < 5 )); then
                warn "Less than 5 GB free — image build needs ~3 GB, runtime can grow"
                confirm "Continue anyway?" "N" || die "Aborted on user request"
            fi
        fi
    fi

    # Memory + swap.
    if [[ -r /proc/meminfo ]]; then
        local mem_kb swap_kb mem_mb swap_mb
        mem_kb="$(awk '/^MemTotal:/ {print $2}' /proc/meminfo)"
        swap_kb="$(awk '/^SwapTotal:/ {print $2}' /proc/meminfo)"
        mem_mb=$((mem_kb / 1024)); swap_mb=$((swap_kb / 1024))
        kv "ram" "${mem_mb} MB total"
        kv "swap" "${swap_mb} MB"
        if (( mem_mb < 1024 )); then
            warn "Less than 1 GB RAM — composer install may OOM during build"
            if (( swap_mb < 1024 )); then
                warn "No usable swap either; consider adding 1-2 GB before retrying"
            fi
        fi
    fi
}

conflict_detection() {
    # Decide MODE automatically if a port is occupied or a host webserver is running.
    # Runs BEFORE choose_mode so the recommendation surfaces upfront.
    step "Environment scan" "Looking for port conflicts and existing webservers"

    # A re-run keeps the mode of the stack it finds unless a flag says otherwise.
    if [[ -z "$MODE" ]]; then
        case "$(env_get COMPOSE_FILE)" in
            "")
                # An install from before COMPOSE_FILE was recorded: its container still carries the proxy label.
                [[ "$(docker inspect --format '{{index .Config.Labels "flute.behind-proxy"}}' "${PROJECT}-app" 2>/dev/null)" == "true" ]] \
                    && MODE="proxy"
                ;;
            *compose.proxy*) MODE="proxy" ;;
            *) MODE="standalone" ;;
        esac
        [[ -z "$MODE" ]] || kv "mode" "$MODE (kept from the existing install)"
    fi

    local web; web="$(detect_host_webserver)"
    if [[ -n "$web" ]]; then
        warn "Host webserver detected: ${C_BOLD}${web}${C_RESET}"
        log  "Recommend proxy mode — Flute container will sit behind it"
        if [[ -z "$MODE" ]]; then
            if confirm "Switch to proxy mode (recommended)?" "Y"; then
                MODE="proxy"
                kv "mode" "proxy (auto)"
            fi
        fi
    fi

    if [[ "$MODE" != "proxy" ]]; then
        if port_in_use 80; then
            warn "Port :80 is already bound on this host"
            if [[ -z "$MODE" ]] && confirm "Switch to proxy mode instead?" "Y"; then
                MODE="proxy"; kv "mode" "proxy (auto)"
            else
                # Suggest 8080 as fallback if not preset and standalone wins.
                if [[ -z "$PRESET_PORT" ]]; then
                    log "Will offer alternate HTTP port at the hostname step"
                    SUGGEST_ALT_PORT=8080
                fi
            fi
        fi
        if port_in_use 443 && [[ "$MODE" != "proxy" ]]; then
            warn "Port :443 is bound — HTTPS will be published on :8443 once a certificate is issued"
            HTTPS_PORT=8443
        fi
    fi

    # Existing Flute project — same compose project name.
    if docker volume ls --format '{{.Name}}' 2>/dev/null | grep -q "^${DB_VOLUME}\$"; then
        warn "Found existing volume ${C_BOLD}${DB_VOLUME}${C_RESET} — a prior Flute install lives here"
        log "Choose later: keep data / backup-then-fresh / wipe"
        PRIOR_INSTALL=1
    fi
}

dns_check() {
    # Verify A record points at our public IP. Only runs in standalone mode
    # because behind-proxy DNS is the proxy's concern.
    [[ "$MODE" == "standalone" ]] || return 0
    [[ -n "${APP_HOST:-}" && "$APP_HOST" != "localhost" ]] || return 0
    command -v dig >/dev/null 2>&1 || { log "dig not available — skipping DNS check"; return 0; }

    step "DNS check" "Does ${APP_HOST} resolve to this host?"

    local resolved my_ip
    resolved="$(dig +short A "$APP_HOST" 2>/dev/null | head -1 || true)"
    my_ip="$(dig +short A myip.opendns.com @resolver1.opendns.com 2>/dev/null || true)"
    [[ -z "$my_ip" ]] && my_ip="$(curl -fsS --max-time 4 https://api.ipify.org 2>/dev/null || true)"

    kv "domain"   "$APP_HOST"
    kv "A record" "${resolved:-<none>}"
    kv "my IP"    "${my_ip:-<unknown>}"

    if [[ -n "$resolved" && -n "$my_ip" && "$resolved" != "$my_ip" ]]; then
        warn "DNS doesn't point here — standalone TLS issuance will fail"
        log "Fix DNS first, or use --proxy mode if a CDN/proxy fronts you"
    elif [[ -z "$resolved" ]]; then
        warn "No A record — TLS issuance will fail until DNS is set"
    else
        ok "DNS aligned"
    fi
}

cloudflare_check() {
    # Detect Cloudflare via NS lookup and write a trusted-proxy snippet.
    [[ -n "${APP_HOST:-}" && "$APP_HOST" != "localhost" ]] || return 0
    command -v dig >/dev/null 2>&1 || return 0

    local ns
    ns="$(dig +short NS "$APP_HOST" 2>/dev/null | head -1 || true)"
    if [[ "$ns" == *cloudflare* ]]; then
        step "Cloudflare detected" "Adding CF IP ranges to nginx trusted proxies"
        write_cloudflare_snippet
        ok "Wrote docker/snippets/cloudflare.conf — see notes in print_summary"
        CLOUDFLARE_ACTIVE=1
    fi
}

write_cloudflare_snippet() {
    mkdir -p docker/snippets
    # Cloudflare IPv4 + IPv6 ranges, baked in at install time.
    # Refresh manually from https://www.cloudflare.com/ips-v4 / -v6
    cat > docker/snippets/cloudflare.conf <<'CFCONF'
# Cloudflare trusted IP ranges — append/`include` into your server { } block.
# Refreshed from https://www.cloudflare.com/ips-v4 and -v6 at install time.

set_real_ip_from 173.245.48.0/20;
set_real_ip_from 103.21.244.0/22;
set_real_ip_from 103.22.200.0/22;
set_real_ip_from 103.31.4.0/22;
set_real_ip_from 141.101.64.0/18;
set_real_ip_from 108.162.192.0/18;
set_real_ip_from 190.93.240.0/20;
set_real_ip_from 188.114.96.0/20;
set_real_ip_from 197.234.240.0/22;
set_real_ip_from 198.41.128.0/17;
set_real_ip_from 162.158.0.0/15;
set_real_ip_from 104.16.0.0/13;
set_real_ip_from 104.24.0.0/14;
set_real_ip_from 172.64.0.0/13;
set_real_ip_from 131.0.72.0/22;

set_real_ip_from 2400:cb00::/32;
set_real_ip_from 2606:4700::/32;
set_real_ip_from 2803:f800::/32;
set_real_ip_from 2405:b500::/32;
set_real_ip_from 2405:8100::/32;
set_real_ip_from 2a06:98c0::/29;
set_real_ip_from 2c0f:f248::/32;

real_ip_header CF-Connecting-IP;
real_ip_recursive on;
CFCONF
}

# ---------------------------------------------------------------------------
# Reverse-proxy snippet generator (host nginx / Caddy / Traefik)
# ---------------------------------------------------------------------------
generate_proxy_snippets() {
    local port; port="$(env_get HTTP_PORT)"; port="${port:-80}"

    # A container that holds :80 itself has no proxy in front of it.
    [[ "$MODE" == "proxy" || "$port" != "80" ]] || return 0
    step "Proxy snippets" "Generating ready-to-paste templates for your reverse proxy"

    mkdir -p docker/snippets

    if [[ "$MODE" == "proxy" ]]; then
        # No port is published in this mode, so a host nginx has nothing to connect to.
        rm -f docker/snippets/nginx.conf
    else
        # ----- nginx (host) ------------------------------------------------
        cat > docker/snippets/nginx.conf <<EOF
# Drop into /etc/nginx/sites-available/flute.conf, then:
#   sudo ln -s /etc/nginx/sites-available/flute.conf /etc/nginx/sites-enabled/
#   sudo nginx -t && sudo systemctl reload nginx
#
# Forwards to the port the Flute container publishes on this host (HTTP_PORT in
# .env).

server {
    listen 80;
    listen [::]:80;
    server_name ${APP_HOST};

    # Let's Encrypt webroot
    location /.well-known/acme-challenge/ {
        root /var/www/letsencrypt;
    }

    location / {
        return 301 https://\$host\$request_uri;
    }
}

server {
    listen 443 ssl http2;
    listen [::]:443 ssl http2;
    server_name ${APP_HOST};

    ssl_certificate     /etc/letsencrypt/live/${APP_HOST}/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/${APP_HOST}/privkey.pem;
    ssl_session_cache shared:SSL:10m;
    ssl_session_timeout 1h;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_prefer_server_ciphers off;

    client_max_body_size 64M;

    location / {
        proxy_pass http://127.0.0.1:${port};
        proxy_http_version 1.1;
        proxy_set_header Host              \$host;
        proxy_set_header X-Real-IP         \$remote_addr;
        proxy_set_header X-Forwarded-For   \$proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto \$scheme;
        proxy_set_header X-Forwarded-Host  \$host;
        proxy_set_header X-Forwarded-Port  \$server_port;
        proxy_read_timeout 60s;
        proxy_send_timeout 60s;
    }
}
EOF
        ok "docker/snippets/nginx.conf"
        return 0
    fi

    # ----- Caddy -----------------------------------------------------------
    cat > docker/snippets/Caddyfile <<EOF
# Drop into /etc/caddy/sites/flute.caddyfile and \`import sites/*.caddyfile\`
# from your main Caddyfile, or add as a top-level site block.

${APP_HOST} {
    encode zstd gzip
    reverse_proxy ${PROJECT}-app:80 {
        header_up X-Real-IP        {remote_host}
        header_up X-Forwarded-Host {host}
    }
}
EOF

    # ----- Traefik labels --------------------------------------------------
    cat > docker/snippets/traefik.labels.yml <<EOF
# Paste into the 'labels:' block of the php service in
# docker/compose.proxy.yaml (replace the commented-out template at the
# bottom) — assumes Traefik v3 with a 'websecure' entrypoint and a
# 'letsencrypt' certresolver.

labels:
  - "traefik.enable=true"
  - "traefik.docker.network=${PROXY_NETWORK:-web}"
  - "traefik.http.routers.flute.rule=Host(\`${APP_HOST}\`)"
  - "traefik.http.routers.flute.entrypoints=websecure"
  - "traefik.http.routers.flute.tls=true"
  - "traefik.http.routers.flute.tls.certresolver=letsencrypt"
  - "traefik.http.services.flute.loadbalancer.server.port=80"
  - "traefik.http.middlewares.flute-hsts.headers.stsSeconds=31536000"
  - "traefik.http.routers.flute.middlewares=flute-hsts"
EOF

    ok "docker/snippets/Caddyfile"
    ok "docker/snippets/traefik.labels.yml"
}

# ---------------------------------------------------------------------------
# Prior Flute install (db volume already exists)
# ---------------------------------------------------------------------------
# Writes a full dump of the existing database to stdout: through the container
# that holds the volume, or through a temporary server when none is running.
dump_existing_db() {
    local dump='mariadb-dump --all-databases --single-transaction --quick'
    local cid; cid="$(docker ps -q --filter "volume=${DB_VOLUME}" | head -1)"

    if [[ -n "$cid" ]]; then
        docker exec "$cid" sh -c "MYSQL_PWD=\"\$MYSQL_ROOT_PASSWORD\" exec $dump -uroot"
        return
    fi

    # The grant tables are skipped: the root password of a stopped stack is not known here.
    docker run --rm -v "${DB_VOLUME}:/var/lib/mysql" --entrypoint /bin/sh mariadb:11 -c "
        mariadbd --user=mysql --skip-networking --skip-grant-tables --socket=/tmp/m.sock >&2 &
        i=0
        until mariadb-admin --socket=/tmp/m.sock ping >/dev/null 2>&1; do
            i=\$((i + 1)); [ \$i -lt 60 ] || exit 1; sleep 1
        done
        $dump --socket=/tmp/m.sock; rc=\$?
        mariadb-admin --socket=/tmp/m.sock shutdown >&2; wait
        exit \$rc"
}

backup_existing_db() {
    local file="$1" log
    log="$(mktemp "${TMPDIR:-/tmp}/flute-install.XXXXXX")"
    mkdir -p "$(dirname "$file")"

    # A dump counts only when mariadb-dump itself succeeded and wrote its last line.
    if dump_existing_db 2>"$log" | gzip -9 > "${file}.partial" \
        && (( $(wc -c < "${file}.partial") > 1024 )) \
        && gzip -dc "${file}.partial" | tail -n 1 | grep -q '^-- Dump completed'; then
        mv "${file}.partial" "$file"
        rm -f "$log"
        return 0
    fi

    rm -f "${file}.partial"
    spinner_stop
    err "Backup failed: mariadb-dump did not finish. Its last lines (full log: ${log}):"
    tail -n 30 "$log" >&2
    return 1
}

existing_install_handle() {
    [[ "${PRIOR_INSTALL:-0}" == "1" ]] || return 0
    [[ "$ACTION" == "install" ]]      || return 0

    step "Prior install" "Found old data volume ${C_BOLD}${DB_VOLUME}${C_RESET}"
    local pick
    choose pick \
        "How should we handle the existing database?" 0 \
        "keep   — reuse the volume, web wizard skipped if already finished" \
        "backup — dump to storage/backup/preinstall-*.sql.gz, then keep" \
        "wipe   — destroy the volume (DESTRUCTIVE)"

    case "$pick" in
        keep)
            ok "Existing data kept"
            ;;
        backup)
            spinner_start "Dumping existing DB before continuing…"
            local file; file="storage/backup/preinstall-$(date -u +%Y%m%d-%H%M%S).sql.gz"
            backup_existing_db "$file" \
                || die "No backup was made and nothing was changed. Fix the cause above, or run again and choose keep."
            spinner_stop
            ok "Backup: ${file} ($(wc -c < "$file" | tr -d ' ') bytes)"
            ;;
        wipe)
            if confirm "Type-confirm: really destroy the existing database?" "N"; then
                docker volume rm -f "$DB_VOLUME" >/dev/null 2>&1 \
                    || die "${DB_VOLUME} is in use and was not removed. Stop the stack (docker compose down) and run again."
                ok "${DB_VOLUME} removed"
            else
                ok "Wipe cancelled — keeping data"
            fi
            ;;
    esac
}

# ---------------------------------------------------------------------------
# systemd unit
# ---------------------------------------------------------------------------
generate_systemd_unit() {
    [[ "$SYSTEMD_UNIT" == "1" ]] || return 0
    [[ "$(uname -s)" == "Linux" ]] || { warn "--systemd is Linux-only"; return 0; }
    command -v systemctl >/dev/null 2>&1 || { warn "systemd not present"; return 0; }

    step "systemd unit" "flute.service auto-starts the stack on boot"

    local unit_path="flute.service"
    cat > "$unit_path" <<EOF
[Unit]
Description=Flute CMS (docker compose)
Requires=docker.service
After=docker.service network-online.target
Wants=network-online.target

[Service]
Type=oneshot
RemainAfterExit=yes
WorkingDirectory=$(pwd)
ExecStart=/usr/bin/docker compose up -d --remove-orphans
ExecStop=/usr/bin/docker compose down
TimeoutStartSec=600

[Install]
WantedBy=multi-user.target
EOF
    ok "Generated $(pwd)/$unit_path"
    log "To install:  sudo cp ${unit_path} /etc/systemd/system/ && sudo systemctl daemon-reload && sudo systemctl enable --now flute"
}

# ---------------------------------------------------------------------------
# Lifecycle commands: --doctor, --reset, --uninstall
# ---------------------------------------------------------------------------
do_doctor() {
    banner
    section_box "Flute doctor" "Diagnostic report"

    require_cmd docker
    detect_compose

    printf '\n  %s%sStack%s\n' "$C_BOLD" "$C_FG" "$C_RESET"
    if [[ -f "$ENV_FILE" ]]; then
        kv ".env"       "present, $(wc -l < "$ENV_FILE") lines"
        kv "compose"    "$(env_get COMPOSE_FILE)"
        kv "profiles"   "$(env_get COMPOSE_PROFILES)"
        kv "cache"      "$(env_get CACHE_DRIVER)"
    else
        kv ".env"       "${C_RED}missing — run ./install.sh${C_RESET}"
    fi

    local services=(db redis php cron queue)
    printf '\n  %s%sContainers%s\n' "$C_BOLD" "$C_FG" "$C_RESET"
    local s cid status
    for s in "${services[@]}"; do
        cid="$("${COMPOSE[@]}" ps -q "$s" 2>/dev/null | head -1)"
        if [[ -z "$cid" ]]; then
            kv "$s" "${C_GRY}not running${C_RESET}"
        else
            status="$(docker inspect --format '{{.State.Status}}{{if .State.Health}}/{{.State.Health.Status}}{{end}}' "$cid" 2>/dev/null || echo unknown)"
            kv "$s" "$status"
        fi
    done

    printf '\n  %s%sConnectivity%s\n' "$C_BOLD" "$C_FG" "$C_RESET"
    if docker ps --format '{{.Names}}' | grep -qx "${PROJECT}-app"; then
        if app_answers; then
            kv "$HEALTH_PATH" "${C_GRN}OK${C_RESET}"
        else
            kv "$HEALTH_PATH" "${C_RED}no answer from the application${C_RESET}"
        fi
    fi

    printf '\n  %s%sVolumes%s\n' "$C_BOLD" "$C_FG" "$C_RESET"
    local v
    for v in "${VOLUMES[@]}"; do
        if docker volume inspect "$v" >/dev/null 2>&1; then
            kv "$v" "exists"
        else
            kv "$v" "${C_GRY}missing${C_RESET}"
        fi
    done
    printf '\n'
}

# Once the web installer has run, config/database.php holds the database password
# as a literal and no longer reads DB_PASSWORD, so a rotation has to reach the
# file too. Exit 3: the literal is not the old password.
config_swap_password() {
    # config_swap_password <old> <new> — both go in on stdin, not on a command line.
    # shellcheck disable=SC2016
    printf '%s\n%s\n' "$1" "$2" | "${COMPOSE[@]}" exec -T php php -r '
        [$old, $new] = explode("\n", stream_get_contents(STDIN));
        $file = "/var/www/html/config/database.php";
        $text = file_get_contents($file);
        $key = "\x27password\x27 => ";
        if (str_contains($text, $key . var_export($old, true))) {
            $text = str_replace($key . var_export($old, true), $key . var_export($new, true), $text);
            file_put_contents($file, $text) !== false || exit(1);
        } elseif (!str_contains($text, "DB_PASSWORD")) {
            exit(3);
        }
    '
}

do_reset() {
    banner
    section_box "Reset secrets" "Regenerate DB / Redis passwords and restart"

    [[ -f "$ENV_FILE" ]] || die ".env not found — run ./install.sh first"
    require_cmd docker; require_cmd openssl; detect_compose

    [[ -n "$(env_get COMPOSE_FILE)" ]] \
        || die ".env has no COMPOSE_FILE, so the compose files of this stack are not known. Run ./install.sh once (add --proxy behind a reverse proxy; .env is kept), then --reset."

    local db_user old_db
    db_user="$(env_get MYSQL_USER)"; old_db="$(env_get MYSQL_PASSWORD)"
    [[ "$db_user" =~ ^[A-Za-z0-9_]+$ && "$db_user" != "root" ]] \
        || die "MYSQL_USER in .env must be a plain name other than root (letters, digits, _)."

    # SQL goes in on stdin; the password is the one the db container was started with.
    local as_root=("${COMPOSE[@]}" exec -T db sh -c "MYSQL_PWD=\"\$MYSQL_ROOT_PASSWORD\" exec mariadb -uroot -N")
    local accounts
    accounts="$(printf "SELECT CONCAT(QUOTE(user), '@', QUOTE(host)) FROM mysql.user WHERE (user = '%s' AND host = '%%') OR (user = 'root' AND host IN ('localhost', '%%'));\n" \
            "$db_user" | "${as_root[@]}" 2>/dev/null)" \
        || die "MariaDB is not running, or refuses the root password its container was started with. Start the stack (docker compose up -d) and run --reset again."
    [[ "$accounts" == *"'${db_user}'@'%'"* ]] \
        || die "MariaDB has no account '${db_user}'@'%' (MYSQL_USER in .env). Nothing was changed."
    "${COMPOSE[@]}" exec -T php true </dev/null >/dev/null 2>&1 \
        || die "The php container is not running. Start the stack (docker compose up -d) and run --reset again."

    confirm "Rotate MYSQL_PASSWORD / MYSQL_ROOT_PASSWORD / REDIS_PASSWORD?" "N" \
        || die "Aborted"

    local new_db new_root new_redis rc=0
    new_db="$(gen_secret)"; new_root="$(gen_secret)"; new_redis="$(gen_secret)"

    # Before anything changes: a directory that takes no new file could not take the new .env either.
    cp "$ENV_FILE" "${ENV_FILE}.bak.$(date +%s)"

    config_swap_password "$old_db" "$new_db" || rc=$?
    case "$rc" in
        0) ;;
        3) die "config/database.php holds a database password other than MYSQL_PASSWORD from .env: the site does not use this account. Nothing was changed." ;;
        *) die "config/database.php could not be rewritten. Nothing was changed." ;;
    esac

    # Only accounts that exist are named: MariaDB applies a multi-account ALTER USER
    # to the ones it finds and fails on the rest, leaving the passwords half changed.
    local sql="ALTER USER" sep=" " account
    while IFS= read -r account; do
        case "$account" in
            "'${db_user}'@"*) sql+="${sep}${account} IDENTIFIED BY '${new_db}'" ;;
            *)                sql+="${sep}${account} IDENTIFIED BY '${new_root}'" ;;
        esac
        sep=", "
    done <<< "$accounts"

    if ! printf '%s;\n' "$sql" | "${as_root[@]}" >/dev/null 2>&1; then
        config_swap_password "$new_db" "$old_db" || true
        die "MariaDB refused the password change. .env and config/database.php are as they were."
    fi
    ok "Passwords changed in MariaDB"

    env_set MYSQL_PASSWORD "$new_db"
    env_set MYSQL_ROOT_PASSWORD "$new_root"
    env_set REDIS_PASSWORD "$new_redis"
    ok ".env rewritten (backup kept)"

    # No service names: Compose recreates every service whose settings changed,
    # Redis included, and leaves services of inactive profiles alone.
    spinner_start "Recreating the services that read the passwords…"
    run_logged "Compose up failed" "${COMPOSE[@]}" up -d --remove-orphans \
        || die "MariaDB and .env already hold the new passwords. Fix the cause above, then run: docker compose up -d"
    spinner_stop
    ok "Services recreated"

    wait_for_healthy \
        || die "The passwords are rotated, but the application does not answer. Check: docker compose logs php"
}

do_uninstall() {
    banner
    section_box "Uninstall" "Stops containers, drops volumes, removes .env"

    require_cmd docker; detect_compose

    warn "This will delete:"
    log  "  • all flute containers"
    log  "  • all flute Docker volumes (db_data, redis_data, letsencrypt)"
    log  "  • .env, .flute-install.lock, docker-compose.certs.yml"
    log  "Code in app/, config/, storage/ on disk is kept."

    confirm "Proceed with uninstall?" "N" || die "Aborted"

    "${COMPOSE[@]}" --profile cache --profile backup --profile ssl \
        down -v --remove-orphans 2>&1 | tail -5 >&2 || true

    # Stragglers — orphan volumes from older naming.
    local v
    for v in "${VOLUMES[@]}"; do
        docker volume rm -f "$v" >/dev/null 2>&1 || true
    done

    rm -f "$ENV_FILE" "${ENV_FILE}.bak."* "$LOCK_FILE" docker-compose.certs.yml flute.service
    rm -rf docker/snippets
    ok "Uninstall complete"
}

# ---------------------------------------------------------------------------
# Main
# ---------------------------------------------------------------------------
main() {
    case "$ACTION" in
        doctor)    do_doctor; exit 0 ;;
        reset)     do_reset; exit 0 ;;
        uninstall) do_uninstall; exit 0 ;;
    esac

    banner
    preflight
    host_preflight
    conflict_detection
    existing_install_handle
    choose_mode
    choose_redis
    collect_config
    dns_check
    cloudflare_check
    ensure_env
    generate_proxy_snippets
    build_and_up
    maybe_redis_fallback
    wait_for_healthy \
        || die "The stack is started, but the application does not answer. Fix the cause above and run ./install.sh again."
    generate_systemd_unit
    print_summary
}

main "$@"
