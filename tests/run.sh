#!/bin/bash
# Run the Agriplex test suites.
#
#   bash tests/run.sh --yes            # everything
#   bash tests/run.sh --yes transport  # only suites whose name contains "transport"
#
# WARNING: reinstalls the demo database before each suite, deleting ALL data
# in the configured database. Never point it at a database you care about.
#
# Needs: the app running (php -S 127.0.0.1:8000 -t public), MySQL, curl, Python 3
# with Pillow + NumPy. The AI suite also needs `python ai/server.py` running;
# it is skipped if the AI service isn't reachable. The Paynow suite starts a
# fake Paynow server on 127.0.0.1:8001 automatically.

source "$(dirname "$0")/lib.sh"

if [ "${1:-}" != "--yes" ]; then
    echo "This deletes all data in database '$DB_NAME' and reloads the demo data before each suite."
    echo "Run again with --yes to continue:  bash tests/run.sh --yes [filter]"
    exit 2
fi
FILTER="${2:-}"

if ! curl -s -o /dev/null "$B/login.php"; then
    echo "The app is not reachable at $B. Start it with:  $PHP -S 127.0.0.1:8000 -t public"
    exit 1
fi

# Keep any real config.local.php safe: some tests write a temporary one.
LOCAL_CFG="$APP/config/config.local.php"
BACKUP=""
if [ -f "$LOCAL_CFG" ]; then
    BACKUP="$S/config.local.php.bak"
    cp "$LOCAL_CFG" "$BACKUP"
fi

FAKE_PID=""
cleanup() {
    [ -n "$FAKE_PID" ] && kill "$FAKE_PID" 2>/dev/null
    if [ -n "$BACKUP" ]; then cp "$BACKUP" "$LOCAL_CFG"; else rm -f "$LOCAL_CFG"; fi
    reset_demo >/dev/null 2>&1
    rm -rf "$S"
}
trap cleanup EXIT

reset_demo() {
    find "$APP/storage" "$APP/public/uploads/listings" -type f ! -name .gitkeep ! -name .htaccess -delete 2>/dev/null
    rm -rf "$APP/storage/logs"
    "$PHP" "$APP/database/install.php" --demo >/dev/null
}

AGRIPLEX_FAKE_PAYNOW_LOG="$FAKE_PAYNOW_LOG" "$PHP" -S 127.0.0.1:8001 "$APP/tests/fakepaynow/router.php" >/dev/null 2>&1 &
FAKE_PID=$!

AI_UP=0
curl -s -o /dev/null "http://127.0.0.1:8090/health" && AI_UP=1

RESULTS=()
FAILED=0
run_suite() { # name, command...
    local name="$1"; shift
    if [ -n "$FILTER" ] && [[ "$name" != *"$FILTER"* ]]; then return; fi
    echo "=== $name"
    if "$@"; then RESULTS+=("PASS  $name"); else RESULTS+=("FAIL  $name"); FAILED=$((FAILED + 1)); fi
}

run_suite "python-ai-unit" python -W ignore -m unittest discover -s "$APP/ai"

for suite in "$APP"/tests/e2e/*.sh; do
    name="$(basename "$suite" .sh)"
    if [[ "$name" == *_ai ]] && [ "$AI_UP" -eq 0 ]; then
        RESULTS+=("SKIP  $name (AI service not running: python ai/server.py)")
        continue
    fi
    reset_demo
    clear_local_config
    run_suite "$name" bash "$suite"
done

reset_demo
local_config '<?php return ["debug" => true];'
run_suite "smoke" bash "$APP/tests/smoke.sh"
clear_local_config

echo
echo "=== Summary"
printf '%s\n' "${RESULTS[@]}"
[ "$FAILED" -eq 0 ]
