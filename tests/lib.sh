#!/bin/bash
# Shared helpers for the Agriplex end-to-end tests. Sourced by tests/e2e/*.sh.
#
# The tests use their own database, server, folders and config file, so they
# never touch your development data:
#   database  agriplex_test (must end in _test)   server  http://127.0.0.1:8010
#   files     tests/.data/storage and public/uploads/test
#   config    tests/.data/config.local.php (written by local_config)
#
# Settings (environment variables, with XAMPP defaults):
#   TEST_PORT      port for the test server (default 8010)
#   PHP            php executable          (default /c/xampp/php/php.exe, else php)
#   MYSQL          mysql client            (default /c/xampp/mysql/bin/mysql.exe, else mysql)
#   DB_HOST/DB_USER/DB_PASS/DB_NAME        (default 127.0.0.1 / root / empty / agriplex_test)

# Paths handed to PHP/Python must be native on Windows (Git Bash's /c/... and /tmp are not).
native_path() { if command -v cygpath >/dev/null 2>&1; then cygpath -m "$1"; else printf '%s' "$1"; fi; }
APP="$(native_path "$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)")"
TEST_PORT="${TEST_PORT:-8010}"
B="http://127.0.0.1:$TEST_PORT"
PHP="${PHP:-$( [ -x /c/xampp/php/php.exe ] && echo /c/xampp/php/php.exe || echo php )}"
MYSQL="${MYSQL:-$( [ -x /c/xampp/mysql/bin/mysql.exe ] && echo /c/xampp/mysql/bin/mysql.exe || echo mysql )}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_USER="${DB_USER:-root}"
DB_NAME="${DB_NAME:-agriplex_test}"
STORE="$APP/tests/.data/storage"
UPLOADS="$APP/public/uploads/test"
# The app, cron scripts and CLI helpers all read these.
export AGRIPLEX_DB_HOST="$DB_HOST" AGRIPLEX_DB_USER="$DB_USER" AGRIPLEX_DB_PASS="${DB_PASS:-}" AGRIPLEX_DB_NAME="$DB_NAME"
export AGRIPLEX_STORAGE_DIR="$STORE" AGRIPLEX_UPLOAD_DIR="$UPLOADS" AGRIPLEX_UPLOAD_URL="/uploads/test"
export AGRIPLEX_CONFIG_LOCAL="$APP/tests/.data/config.local.php" AGRIPLEX_APP_URL="$B"
mkdir -p "$STORE" "$UPLOADS"
case "$DB_NAME" in
    *_test) ;;
    *) echo "Refusing to run: the test database name must end in _test (got '$DB_NAME'). The tests delete all its data."; exit 2 ;;
esac
FAKE_PAYNOW_LOG="${AGRIPLEX_FAKE_PAYNOW_LOG:-$(native_path "${TMPDIR:-/tmp}")/agriplex_fake_paynow.txt}"

# Per-suite scratch space: cookie jars, generated images.
S="$(native_path "$(mktemp -d)")"
D="$S/jars"
mkdir -p "$D"
trap 'rm -rf "$S"' EXIT

PASSES=0
FAILS=0
cd "$APP" || exit 1

# Same clock as the app (see db() in includes/bootstrap.php), whatever time zone the server runs in.
TZ_OFFSET="$("$PHP" -r 'date_default_timezone_set((require "config/config.php")["timezone"]); echo date("P");' 2>/dev/null)"
SQL() { "$MYSQL" -h "$DB_HOST" -u "$DB_USER" ${DB_PASS:+-p"$DB_PASS"} --default-character-set=utf8mb4 "$DB_NAME" -N -e "SET time_zone = '${TZ_OFFSET:-+02:00}'; $1"; }

# CSRF token from a page (cookie jar $1, path $2).
tok() { curl -s -b "$D/$1" -c "$D/$1" "$B$2" | grep -o 'name="_csrf" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//'; }

# Current authenticator code for a user with two-factor login (email or phone).
totp() { "$PHP" "$APP/tests/totp_code.php" "$1"; }
# Log in (jar, email or phone, [password]). Accounts with two-factor login
# (the demo admins) get the code step done too, as the phone app would.
login() { login_url "$@" >/dev/null; }
# Same, printing where the login finally redirected to.
login_url() {
    local t where
    t=$(tok "$1" /login.php)
    where=$(curl -s -b "$D/$1" -c "$D/$1" -o /dev/null -w "%{redirect_url}" -d "_csrf=$t&email=$2&password=${3:-Agriplex@123}" "$B/login.php")
    if [[ "$where" == *login_2fa.php* ]]; then
        t=$(tok "$1" /login_2fa.php)
        where=$(curl -s -b "$D/$1" -c "$D/$1" -o /dev/null -w "%{redirect_url}" -d "_csrf=$t&code=$(totp "$2")" "$B/login_2fa.php")
    fi
    printf '%s' "$where"
}

# Form data goes through stdin (-d @-): Git Bash would otherwise rewrite values
# that look like Unix paths (e.g. "back=/listings.php") before curl sees them.
# POST to a page using a token from the same page: prints "code redirect".
post() { local t; t=$(tok "$1" "$2"); printf '%s' "_csrf=$t&$3" | curl -s -b "$D/$1" -c "$D/$1" -o /dev/null -w "%{http_code} %{redirect_url}" -d @- "$B$2"; }
# POST to $3 using a token from page $2 (for post-only endpoints).
postto() { local t; t=$(tok "$1" "$2"); printf '%s' "_csrf=$t&$4" | curl -s -b "$D/$1" -c "$D/$1" -o /dev/null -w "%{http_code} %{redirect_url}" -d @- "$B$3"; }
# POST and print the response body.
postbody() { local t; t=$(tok "$1" "$2"); printf '%s' "_csrf=$t&$3" | curl -s -b "$D/$1" -c "$D/$1" -d @- "$B$2"; }
get() { curl -s -b "$D/$1" -c "$D/$1" "$B$2"; }

check() {
    if [ "$2" == "$3" ]; then
        echo "PASS  $1"; PASSES=$((PASSES + 1))
    else
        echo "FAIL  $1  (expected '$3', got '$2')"; FAILS=$((FAILS + 1))
    fi
}

# "1" if the text contains the pattern at least once, else "0".
has() { grep -q -- "$2" <<< "$1" && echo 1 || echo 0; }

# Today's SMS/WhatsApp log (messaging driver 'log'), and a number as it is masked there.
msglog() { printf '%s' "$STORE/logs/messages-$(date +%F).log"; }
masked() { local n="${1:1}"; printf '+263%s***%s' "${n:0:2}" "${n: -4}"; }

# Run queued AI photo checks now (the app queues them for cron/ai_worker.php).
ai_work() { "$PHP" "$APP/cron/ai_worker.php" --once >/dev/null; }
# Same, letting jobs that failed because the AI service was down use up their retries.
ai_work_retries() {
    local i
    for i in 1 2 3; do
        SQL "UPDATE ai_jobs SET started_at = started_at - INTERVAL 5 MINUTE WHERE status = 'queued' AND started_at IS NOT NULL"
        ai_work
    done
}
# Crop doctor check (jar, crop, photo file): uploads, runs the AI worker and
# prints the result page (or the form page with its error).
doctor() {
    local t out loc
    t=$(tok "$1" /crop_doctor.php)
    out=$(curl -s -b "$D/$1" -c "$D/$1" -w '~~%{redirect_url}' -F "_csrf=$t" -F "crop=$2" -F "photo=@$3" "$B/crop_doctor.php")
    loc="${out##*~~}"
    if [ -z "$loc" ]; then printf '%s' "${out%~~*}"; return; fi
    ai_work
    curl -s -b "$D/$1" -c "$D/$1" "$loc"
}

# Write a temporary config.local.php for one part of a test (the runner backs up any real one).
local_config() { printf '%s' "$1" > "$AGRIPLEX_CONFIG_LOCAL"; }
clear_local_config() { rm -f "$AGRIPLEX_CONFIG_LOCAL"; }

finish() {
    echo "-- $(basename "$0"): $PASSES passed, $FAILS failed"
    [ "$FAILS" -eq 0 ]
}
