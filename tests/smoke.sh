#!/bin/bash
# Smoke test: load every page as every kind of user and fail on server errors
# or PHP warnings. Runs with debug output on (tests/run.sh sets that up).
source "$(dirname "$0")/lib.sh"

USERS="buyer:buyer@agriplex.test farmer:farmer@agriplex.test t1:transporter@agriplex.test agent:agent@agriplex.test admin:admin@agriplex.test chipo:0770000008"
for u in $USERS; do login "${u%%:*}" "${u#*:}"; done

PAGES="/ /listings.php /listing.php?id=1 /login.php /register.php /dashboard.php /my_listings.php /listing_edit.php
/negotiations.php /orders.php /jobs.php /crop_doctor.php /learn.php /article.php?slug=grading-your-produce /prices.php
/notifications.php /profile.php /plans.php /finance.php /saved_searches.php /agent/farmers.php
/admin/index.php /admin/users.php /admin/listings.php /admin/orders.php /admin/deliveries.php /admin/disputes.php
/admin/payments.php /admin/payouts.php /admin/articles.php /admin/partners.php /admin/referrals.php
/admin/audit.php /admin/2fa.php /login_2fa.php"

for jar in buyer farmer t1 agent admin chipo anon; do
    problems=0
    for p in $PAGES; do
        out=$(curl -s -b "$D/$jar" -w '\n%{http_code}' "$B$p")
        code=$(tail -1 <<< "$out")
        if [ "$code" = "500" ] || grep -q -E "Fatal error|Warning:|Notice:|Deprecated:|Uncaught" <<< "$out"; then
            echo "      $jar $p ($code): $(grep -o -E '(Fatal error|Warning|Notice|Deprecated|Uncaught)[^<]{0,160}' <<< "$out" | head -1)"
            problems=$((problems + 1))
        fi
    done
    check "all pages load cleanly as $jar" "$problems" "0"
done

# Lite mode: data-saver header, footer switch, and the user's choice winning.
check "normal pages use the full design" "$(has "$(curl -s "$B/")" 'class="lite"')" "0"
check "Save-Data header switches to lite mode" "$(has "$(curl -s -H 'Save-Data: on' "$B/")" 'class="lite"')" "1"
check "responses vary by Save-Data" "$(curl -s -D - -o /dev/null "$B/" | grep -ic '^vary: save-data')" "1"
check "footer switch turns lite mode on and returns to the page" "$(postto lite / /lite.php "lite=1&back=/listings.php")" "302 $B/listings.php"
check "lite mode remembered" "$(has "$(get lite /)" 'class="lite"')" "1"
postto lite / /lite.php "lite=0&back=/" >/dev/null
check "user's choice beats the Save-Data header" "$(has "$(curl -s -b "$D/lite" -H 'Save-Data: on' "$B/")" 'class="lite"')" "0"
check "switch never redirects off-site" "$(postto lite / /lite.php "lite=1&back=//evil.example" | cut -d' ' -f2)" "$B/"
finish
