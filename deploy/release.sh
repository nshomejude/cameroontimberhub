#!/usr/bin/env bash
# Safe production release. Runs ON the server as root.
#   deploy/release.sh [--dry-run] [--migrate] [--bundle PATH] [--domain HOST]
# The FPM unit / PHP binary are DETECTED from nginx + ss, never hardcoded.
set -Eeuo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib.sh
source "$SCRIPT_DIR/lib.sh"

APP_DIR="${APP_DIR:-/home/timberhub/htdocs/www.cameroontimberhub.com}"
APP_USER="${APP_USER:-timberhub}"
DOMAIN="${DOMAIN:-www.cameroontimberhub.com}"
BUNDLE="${BUNDLE:-/tmp/deploy.bundle}"
NGINX_DIR="${NGINX_DIR:-/etc/nginx}"
QUEUE_UNIT="${QUEUE_UNIT:-timberhub-queue.service}"
DRY_RUN=0; MIGRATE=0

while [[ $# -gt 0 ]]; do
  case "$1" in
    --dry-run) DRY_RUN=1 ;;
    --migrate) MIGRATE=1 ;;
    --bundle) BUNDLE="$2"; shift ;;
    --domain) DOMAIN="$2"; shift ;;
    -h|--help) sed -n '2,4p' "$0"; exit 0 ;;
    *) echo "unknown arg: $1" >&2; exit 2 ;;
  esac
  shift
done

log()  { echo "[release] $*"; }
die()  { echo "[release] ABORT: $*" >&2; exit 1; }
as_app() { sudo -u "$APP_USER" "$@"; }
git_app() { as_app git -C "$APP_DIR" "$@"; }

[[ -d "$APP_DIR/.git" ]] || die "$APP_DIR is not a git checkout"
[[ -f "$BUNDLE" ]] || die "bundle not found: $BUNDLE (scp it first, see RUNBOOK)"

# ---------------------------------------------------------------- PREFLIGHT
# Nothing below mutates the working tree or master until the DEPLOY section.
ROLLBACK_SHA="$(git_app rev-parse HEAD)"
log "ROLLBACK_SHA=$ROLLBACK_SHA"

site_conf="$(grep -l "$DOMAIN" "$NGINX_DIR"/sites-enabled/* "$NGINX_DIR"/conf.d/*.conf 2>/dev/null | head -n1 || true)"
[[ -n "$site_conf" ]] || die "no nginx conf mentions $DOMAIN"
target="$(fastcgi_target_from_conf < "$site_conf")"
[[ -n "$target" ]] || die "no fastcgi_pass in $site_conf"
port="$(port_from_target "$target")" || die "fastcgi_pass '$target' is not host:port (unix socket?); extend detection"
proc="$(ss -ltnp | process_for_port "$port")"
[[ -n "$proc" ]] || die "nothing listening on port $port"
PHPVER="$(fpm_version_from_name "$proc")" || die "cannot derive PHP version from process '$proc'"
FPM_UNIT="$(fpm_unit_for_version "$PHPVER")"
PHP_BIN="$(php_bin_for_version "$PHPVER")"
[[ -x "$PHP_BIN" ]] || die "$PHP_BIN missing"
systemctl cat "$FPM_UNIT" >/dev/null 2>&1 || die "unit $FPM_UNIT does not exist"
log "conf=$site_conf upstream=$target port=$port process=$proc -> php $PHPVER, unit $FPM_UNIT, bin $PHP_BIN"

# Fetch the bundle into a temp ref WITHOUT moving master.
git_app fetch --quiet --force "$BUNDLE" "HEAD:refs/deploy/incoming" || die "cannot fetch bundle"
NEW_SHA="$(git_app rev-parse refs/deploy/incoming)"
git_app merge-base --is-ancestor "$ROLLBACK_SHA" "$NEW_SHA" || die "bundle HEAD $NEW_SHA is not a fast-forward of $ROLLBACK_SHA"
log "NEW_SHA=$NEW_SHA"
CHANGED="$(git_app diff --name-only "$ROLLBACK_SHA" "$NEW_SHA")"
COMPOSER_CHANGED=0
if composer_changed "$CHANGED"; then COMPOSER_CHANGED=1; fi
log "composer files changed: $COMPOSER_CHANGED"

if (( COMPOSER_CHANGED )); then
  tmp="$(mktemp -d)"; trap 'rm -rf "$tmp"' EXIT
  git_app show "$NEW_SHA:composer.json" > "$tmp/composer.json"
  git_app show "$NEW_SHA:composer.lock" > "$tmp/composer.lock"
  chmod -R a+rX "$tmp"
  log "composer check-platform-reqs (NEW lock) with $PHP_BIN"
  (cd "$tmp" && as_app "$PHP_BIN" "$(command -v composer)" check-platform-reqs --lock --no-dev) \
    || die "new composer.lock is NOT compatible with PHP $PHPVER served by $FPM_UNIT; nothing was changed"
fi

log "php -l on changed PHP files with $PHP_BIN"
while IFS= read -r f; do
  [[ -z "$f" ]] && continue
  if git_app cat-file -e "$NEW_SHA:$f" 2>/dev/null; then
    git_app show "$NEW_SHA:$f" | "$PHP_BIN" -l >/dev/null || die "syntax error in $f"
  fi
done < <(filter_php_files <<<"$CHANGED")

if (( DRY_RUN )); then
  log "DRY-RUN preflight passed. Would: ff-only pull $NEW_SHA; composer install=$COMPOSER_CHANGED (with $PHP_BIN); migrate=$MIGRATE (backup first); filament:upgrade; config/route/view/event caches; filament:cache-components; scramble:clear; queue:restart; restart $QUEUE_UNIT; reload $FPM_UNIT; smoke https://$DOMAIN/{up,health/deep,login,marketplace}; auto-rollback to $ROLLBACK_SHA on failure"
  exit 0
fi

# ---------------------------------------------------------------- helpers
artisan() { as_app bash -c "cd '$APP_DIR' && '$PHP_BIN' artisan $*"; }
composer_install() {
  as_app bash -c "cd '$APP_DIR' && '$PHP_BIN' \"\$(command -v composer)\" install --no-dev --optimize-autoloader --no-interaction"
}
rebuild_and_restart() {
  artisan filament:upgrade
  artisan config:cache; artisan route:cache; artisan view:cache; artisan event:cache
  artisan filament:cache-components; artisan scramble:clear
  artisan queue:restart
  systemctl restart "$QUEUE_UNIT"
  systemctl reload "$FPM_UNIT"
}
smoke() {
  local path code attempt good all=1
  for path in /up /health/deep /login /marketplace; do
    good=0; code=000
    for attempt in 1 2 3; do
      code="$(curl -s -o /dev/null -m 10 -w '%{http_code}' "https://$DOMAIN$path" || true)"
      if [[ "$code" == "200" ]]; then good=1; break; fi
      log "smoke $path attempt $attempt -> $code"
      (( attempt < 3 )) && sleep 7
    done
    if (( good )); then log "smoke OK $path"; else log "smoke FAIL $path (last $code)"; all=0; fi
  done
  (( all ))
}
rollback() {
  trap - ERR
  set +e +E
  echo "################################################################"
  echo "#  RELEASE FAILED - ROLLING BACK to $ROLLBACK_SHA"
  echo "################################################################"
  git_app reset --hard "$ROLLBACK_SHA"
  if ! git_app diff --quiet "$NEW_SHA" "$ROLLBACK_SHA" -- composer.json composer.lock; then composer_install; fi
  rebuild_and_restart
  local rb
  if smoke; then rb="rollback smoke PASSED"; else rb="ROLLBACK SMOKE STILL FAILING - MANUAL INTERVENTION NOW"; fi
  echo "################################################################"
  echo "#  ROLLED BACK to $ROLLBACK_SHA (failed release: $NEW_SHA)"
  echo "#  FPM unit: $FPM_UNIT   php: $PHP_BIN"
  echo "#  $rb"
  echo "#  Migrations (if --migrate) were NOT reverted; restore from the pre-migrate dump if needed."
  echo "################################################################"
  exit 1
}

# ---------------------------------------------------------------- DEPLOY
trap rollback ERR
git_app pull --ff-only "$BUNDLE" HEAD:master
if (( COMPOSER_CHANGED )); then composer_install; fi
if (( MIGRATE )); then
  if [[ -x "$SCRIPT_DIR/backup.sh" ]]; then
    "$SCRIPT_DIR/backup.sh"
  else
    dump="/root/pre-migrate-$(date +%Y%m%d%H%M%S).sql.gz"
    db="$(as_app bash -c "cd '$APP_DIR' && grep -E '^DB_DATABASE=' .env | cut -d= -f2-")"
    log "no deploy/backup.sh; pg_dump '$db' -> $dump"
    sudo -u postgres pg_dump "$db" | gzip > "$dump"
  fi
  artisan migrate --force
fi
rebuild_and_restart
log "SMOKE"
smoke
trap - ERR
log "RELEASE OK: $ROLLBACK_SHA -> $NEW_SHA on $FPM_UNIT (php $PHPVER)"
