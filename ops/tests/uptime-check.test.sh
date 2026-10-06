#!/usr/bin/env bash
# Tests for ops/uptime-check.sh state logic. Run: bash ops/tests/uptime-check.test.sh
set -u
HERE="$(cd "$(dirname "$0")" && pwd)"
SCRIPT="$HERE/../uptime-check.sh"
T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
pass=0; failn=0

export ENV_FILE="$T/uptime.env" STATE_FILE="$T/state" NOTIFY_LOG="$T/notify.log"
printf 'UPTIME_ALERT_EMAIL=x@example.com\n' > "$ENV_FILE"
export STAT_CMD="bash $HERE/fake-stat.sh"; setmode() { echo "$1" > "$ENV_FILE.mode"; }; setmode 600
cat > "$T/notify.sh" <<'E'
#!/usr/bin/env bash
echo "$1" >> "$NOTIFY_LOG"
E
chmod +x "$T/notify.sh"; export NOTIFY_CMD="$T/notify.sh"

ok()   { CHECK_CMD=true bash "$SCRIPT" >/dev/null; }
bad()  { CHECK_CMD=false bash "$SCRIPT" >/dev/null; }
count(){ [ -f "$NOTIFY_LOG" ] && wc -l < "$NOTIFY_LOG" | tr -d ' ' || echo 0; }
reset(){ rm -f "$STATE_FILE" "$NOTIFY_LOG"; }
assert(){ if [ "$2" = "$3" ]; then pass=$((pass+1)); else failn=$((failn+1)); echo "FAIL: $1 (expected '$3', got '$2')"; fi; }

reset; bad
assert "1 failure: no alert" "$(count)" 0
bad
assert "2 failures: one alert" "$(count)" 1
grep -q '^DOWN' "$NOTIFY_LOG"; assert "alert is DOWN" "$?" 0
bad; bad; bad
assert "more failures: still one alert" "$(count)" 1
ok
assert "recovery: one more message" "$(count)" 2
tail -1 "$NOTIFY_LOG" | grep -q '^RECOVERED'; assert "last is RECOVERED" "$?" 0
ok; ok
assert "healthy: no more messages" "$(count)" 2

reset; bad; ok; bad
assert "non-consecutive failures: no alert" "$(count)" 0
ok
assert "single blip: no recovered msg" "$(count)" 0

reset; bad; bad; ok; bad; bad
assert "second outage alerts again" "$(count)" 3

# missing env file -> inert, exit 0
out="$(ENV_FILE="$T/nope" CHECK_CMD=false bash "$SCRIPT")"; rc=$?
assert "missing env: exit 0" "$rc" 0
case "$out" in *inert*) assert "missing env: notice" 1 1 ;; *) assert "missing env: notice" 0 1 ;; esac

# bad perms -> refuse
setmode 644; reset
CHECK_CMD=false bash "$SCRIPT" >/dev/null 2>&1; rc=$?
assert "mode 644 refused (nonzero)" "$([ $rc -ne 0 ] && echo y)" y
assert "mode 644: no state written" "$([ -f "$STATE_FILE" ] && echo y || echo n)" n
setmode 400; ok; assert "mode 400 accepted" "$([ -f "$STATE_FILE" ] && echo y)" y

echo "passed=$pass failed=$failn"
[ "$failn" -eq 0 ]
