#!/bin/bash
# Run the Agriplex test suites.
#
#   bash tests/run.sh               # everything
#   bash tests/run.sh transport     # only suites whose name contains "transport"
#
# The tests run against their own database (agriplex_test, created if
# missing and reinstalled before each suite), their own PHP server on
# 127.0.0.1:8010 (started here) and their own folders (tests/.data and
# public/uploads/test). Your development database, uploads and
# config/config.local.php are not touched. See tests/lib.sh for settings.
#
# Needs: PHP, MySQL/MariaDB, curl, Python 3 with Pillow + NumPy. The AI suite
# also needs `python ai/server.py` running; it is skipped if the AI service
# isn't reachable. The Paynow suite starts a fake Paynow server on
# 127.0.0.1:8001 automatically.

source "$(dirname "$0")/lib.sh"

FILTER=""
for arg in "$@"; do
    [ "$arg" = "--yes" ] && continue # accepted for compatibility; no longer needed
    FILTER="$arg"
done

if ! "$MYSQL" -h "$DB_HOST" -u "$DB_USER" ${DB_PASS:+-p"$DB_PASS"} -e "CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"; then
    echo "Cannot reach MySQL at $DB_HOST as $DB_USER."
    exit 1
fi

APP_PID=""
FAKE_PID=""
cleanup() {
    [ -n "$FAKE_PID" ] && kill "$FAKE_PID" 2>/dev/null
    [ -n "$APP_PID" ] && kill "$APP_PID" 2>/dev/null
    clear_local_config
    rm -rf "$S"
}
trap cleanup EXIT

reset_demo() {
    find "$STORE" "$UPLOADS" -type f -delete 2>/dev/null
    "$PHP" "$APP/database/install.php" --demo >/dev/null
}

# The app under test, with the test settings exported by lib.sh.
mkdir -p "$STORE/sessions"
# No opcode cache: tests rewrite the settings file several times a second.
"$PHP" -d session.save_path="$STORE/sessions" -d opcache.enable=0 -d opcache.enable_cli=0 -S "127.0.0.1:$TEST_PORT" -t "$APP/public" >/dev/null 2>&1 &
APP_PID=$!
AGRIPLEX_FAKE_PAYNOW_LOG="$FAKE_PAYNOW_LOG" "$PHP" -S 127.0.0.1:8001 "$APP/tests/fakepaynow/router.php" >/dev/null 2>&1 &
FAKE_PID=$!
reset_demo
for i in $(seq 1 50); do curl -s -o /dev/null "$B/login.php" && break; sleep 0.2; done
if ! curl -s -o /dev/null "$B/login.php"; then
    echo "The test server did not start on $B (is port $TEST_PORT free?)."
    exit 1
fi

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

run_suite "translations" "$PHP" "$APP/tests/i18n_check.php"
run_suite "php-unit" "$PHP" "$APP/tests/unit/run.php"
run_suite "python-ai-unit" python -W ignore -m unittest discover -s "$APP/ai"

for suite in "$APP"/tests/e2e/*.sh; do
    name="$(basename "$suite" .sh)"
    if [[ "$name" == *_ai ]] && [ "$AI_UP" -eq 0 ]; then
        RESULTS+=("SKIP  $name (AI service not running: python ai/server.py)")
        continue
    fi
    if [ -n "$FILTER" ] && [[ "$name" != *"$FILTER"* ]]; then continue; fi
    reset_demo
    clear_local_config
    run_suite "$name" bash "$suite"
done

if [ -z "$FILTER" ] || [[ "smoke" == *"$FILTER"* ]]; then
    reset_demo
    local_config '<?php return ["debug" => true];'
    run_suite "smoke" bash "$APP/tests/smoke.sh"
    clear_local_config
fi

echo
echo "=== Summary"
printf '%s\n' "${RESULTS[@]}"
[ "$FAILED" -eq 0 ]
