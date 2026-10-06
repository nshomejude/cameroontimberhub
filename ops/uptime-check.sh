#!/usr/bin/env bash
# Uptime check for cron (every minute). See docs/ops/RUNBOOK.md.
#
# Checks /up and /health/deep; after 2 consecutive failures sends ONE alert,
# and sends ONE "RECOVERED" message when the site comes back.
#
# Secrets live only in /etc/cth/uptime.env (mode 600/400):
#   UPTIME_ALERT_EMAIL=ops@example.com
#   UPTIME_ALERT_WEBHOOK=https://hooks.example/...   (optional)
#
# Overridable for tests: ENV_FILE, STATE_FILE, CHECK_CMD, NOTIFY_CMD,
# BASE_URL, FAIL_THRESHOLD.
set -u

ENV_FILE="${ENV_FILE:-/etc/cth/uptime.env}"
STATE_FILE="${STATE_FILE:-/var/tmp/cth-uptime.state}"
BASE_URL="${BASE_URL:-https://www.cameroontimberhub.com}"
FAIL_THRESHOLD="${FAIL_THRESHOLD:-2}"

if [ ! -f "$ENV_FILE" ]; then
  echo "uptime-check: $ENV_FILE not found; inert (see docs/ops/RUNBOOK.md)"
  exit 0
fi

# STAT_CMD is a test seam; default reports the octal file mode.
mode="$(${STAT_CMD:-stat -c %a} "$ENV_FILE" 2>/dev/null)"
case "$mode" in
  600|400) ;;
  *) echo "uptime-check: refusing to read $ENV_FILE (mode $mode, must be 600 or 400)" >&2; exit 1 ;;
esac

UPTIME_ALERT_EMAIL=""
UPTIME_ALERT_WEBHOOK=""
# shellcheck disable=SC1090
. "$ENV_FILE"

default_check() {
  curl -fsS --max-time 10 -o /dev/null "$BASE_URL/up" \
    && curl -fsS --max-time 10 -o /dev/null "$BASE_URL/health/deep"
}

notify() { # $1 subject, $2 body
  if [ -n "${NOTIFY_CMD:-}" ]; then
    $NOTIFY_CMD "$1" "$2"
    return
  fi
  if [ -n "$UPTIME_ALERT_EMAIL" ]; then
    if command -v mail >/dev/null 2>&1; then
      printf '%s\n' "$2" | mail -s "$1" "$UPTIME_ALERT_EMAIL"
    elif command -v sendmail >/dev/null 2>&1; then
      printf 'To: %s\nSubject: %s\n\n%s\n' "$UPTIME_ALERT_EMAIL" "$1" "$2" | sendmail -t
    fi
  fi
  if [ -n "$UPTIME_ALERT_WEBHOOK" ]; then
    curl -fsS --max-time 10 -X POST -H 'Content-Type: application/json' \
      -d "{\"text\":\"$1 - $2\"}" "$UPTIME_ALERT_WEBHOOK" >/dev/null 2>&1 || true
  fi
}

# State file: "<consecutive_failures> <alerted 0|1>"
fails=0; alerted=0
if [ -f "$STATE_FILE" ]; then
  read -r fails alerted < "$STATE_FILE" || true
  case "$fails" in ''|*[!0-9]*) fails=0 ;; esac
  case "$alerted" in 0|1) ;; *) alerted=0 ;; esac
fi

if [ -n "${CHECK_CMD:-}" ]; then
  $CHECK_CMD >/dev/null 2>&1; rc=$?
else
  default_check 2>/dev/null; rc=$?
fi

host="$(hostname 2>/dev/null || echo server)"
now="$(date -u '+%Y-%m-%d %H:%M:%S UTC')"

if [ "$rc" -eq 0 ]; then
  if [ "$alerted" -eq 1 ]; then
    notify "RECOVERED: cameroontimberhub.com is back up" "Site responded OK at $now after $fails consecutive failed checks (checked from $host)."
  fi
  echo "0 0" > "$STATE_FILE"
else
  fails=$((fails + 1))
  if [ "$fails" -ge "$FAIL_THRESHOLD" ] && [ "$alerted" -eq 0 ]; then
    notify "DOWN: cameroontimberhub.com health check failing" "$fails consecutive failures of $BASE_URL/up or /health/deep as of $now (checked from $host)."
    alerted=1
  fi
  echo "$fails $alerted" > "$STATE_FILE"
fi
exit 0
