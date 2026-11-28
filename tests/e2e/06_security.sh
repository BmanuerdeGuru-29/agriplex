#!/bin/bash
# Security hardening: login redirect guard, login throttling, payout changes,
# SMS codes, seller verification, audit log, headers, production checks and
# the reminder before automatic payment release.
# Run through tests/run.sh, which reinstalls the demo database first.
source "$(dirname "$0")/../lib.sh"

make_order() {
  post buyer "/listing.php?id=$1" "price=$3&quantity=$2&grade=A" >/dev/null
  local n=$(SQL "SELECT MAX(id) FROM negotiations WHERE listing_id=$1")
  post $4 "/negotiation.php?id=$n" "action=accept" >/dev/null
  SQL "SELECT id FROM orders WHERE negotiation_id=$n"
}
pay_web() {
  post buyer "/order.php?id=$1" "action=pay&delivery_address=Harare&method=web" >/dev/null
  local ref=$(SQL "SELECT provider_ref FROM payments WHERE order_id=$1 ORDER BY id DESC LIMIT 1")
  post buyer "/pay/sandbox.php?ref=$ref" "outcome=success" >/dev/null
}
# Latest SMS code sent to a number (sends the queue to the log first).
code_for() {
  "$PHP" "$APP/cron/send_messages.php" >/dev/null
  grep "to +263${1:1}:" "$APP/storage/logs/messages.log" | grep -o 'Agriplex code: [0-9]\{6\}' | tail -1 | grep -o '[0-9]\{6\}'
}

echo "== 1. Login redirect only goes to local pages"
for bad in '/%5Cevil.example/x' '/%09/evil.example' '//evil.example' 'https://evil.example'; do
  t=$(tok r /login.php)
  where=$(printf '%s' "_csrf=$t&email=buyer@agriplex.test&password=Agriplex%40123&next=$bad" | curl -s -b "$D/r" -c "$D/r" -o /dev/null -w '%{redirect_url}' -d @- "$B/login.php")
  check "next=$bad stays on site" "$(has "$where" 'evil.example')" "0"
  rm -f "$D/r"
done
t=$(tok r /login.php)
where=$(printf '%s' "_csrf=$t&email=buyer@agriplex.test&password=Agriplex%40123&next=%2Forders.php" | curl -s -b "$D/r" -c "$D/r" -o /dev/null -w '%{redirect_url}' -d @- "$B/login.php")
check "local next still works" "$(has "$where" '/orders.php')" "1"

echo "== 2. Login throttling survives new cookies"
for i in 1 2 3 4 5; do rm -f "$D/x"; login x farmer2@agriplex.test wrong-password; done
rm -f "$D/x"
t=$(tok x /login.php)
body=$(printf '%s' "_csrf=$t&email=farmer2@agriplex.test&password=Agriplex%40123" | curl -s -b "$D/x" -c "$D/x" -d @- "$B/login.php")
check "6th try locked even with right password and fresh cookies" "$(has "$body" 'Too many failed attempts')" "1"
check "attempts stored in the database" "$(SQL "SELECT COUNT(*) FROM login_attempts WHERE identifier='farmer2@agriplex.test' AND succeeded=0")" "5"
check "other accounts unaffected" "$(login_url ok buyer@agriplex.test | grep -c dashboard)" "1"
rm -f "$D/x"
check "unknown accounts locked the same way (no hint they don't exist)" "$(for i in 1 2 3 4 5 6; do rm -f "$D/x"; t=$(tok x /login.php); printf '%s' "_csrf=$t&email=nobody@agriplex.test&password=x" | curl -s -b "$D/x" -c "$D/x" -d @- "$B/login.php"; done | grep -c 'Too many failed attempts')" "1"

login buyer buyer@agriplex.test; login farmer farmer@agriplex.test; login admin admin@agriplex.test

echo "== 3. Changing payout details"
PROF="name=Farai+Ndlovu&organization=Harare+Fresh+Produce+Traders&phone=0770000004&district=Harare&state=Harare&payout_method=ecocash&payout_account=0771112223&payout_name=Farai+Ndlovu"
r=$(postbody buyer /profile.php "$PROF" | grep -c 'Enter your password to change your payout details')
check "payout change without password refused" "$r" "1"
check "payout number unchanged" "$(SQL "SELECT payout_account FROM users WHERE email='buyer@agriplex.test'")" "0770000004"
r=$(postbody buyer /profile.php "$PROF&payout_password=wrong" | grep -c 'Enter your password')
check "wrong password refused" "$r" "1"
post buyer /profile.php "$PROF&payout_password=Agriplex%40123" >/dev/null
check "payout changed with password, marked unconfirmed" "$(SQL "SELECT CONCAT(payout_account,'/',payout_verified_at IS NULL,'/',payout_changed_at IS NOT NULL) FROM users WHERE email='buyer@agriplex.test'")" "0771112223/1/1"
check "owner alerted about the change" "$(SQL "SELECT COUNT(*) FROM notifications n JOIN users u ON u.id=n.user_id WHERE u.email='buyer@agriplex.test' AND n.event='payout_changed'")" "1"
check "alert texted to the number already on file" "$(SQL "SELECT COUNT(*) FROM outbound_messages WHERE to_number='+263770000004' AND body LIKE '%payout details were changed%'")" "1"
check "code sent to the new wallet number" "$(SQL "SELECT COUNT(*) FROM phone_codes p JOIN users u ON u.id=p.user_id WHERE u.email='buyer@agriplex.test' AND p.purpose='payout' AND p.target='0771112223'")" "1"
check "profile asks for the code" "$(get buyer /profile.php | grep -c 'Confirm payout number')" "1"
BUYER=$(SQL "SELECT id FROM users WHERE email='buyer@agriplex.test'")
check "payouts to it are held" "$("$PHP" -r 'require "includes/bootstrap.php"; $u = db()->query("SELECT * FROM users WHERE id='"$BUYER"'")->fetch(); echo payout_hold_reason($u) === null ? "send" : "hold";')" "hold"
r=$(postbody buyer /profile.php "action=verify_payout&code=000000" | grep -c 'not correct\|expired')
check "wrong code refused" "$r" "1"
CODE=$(code_for 0771112223)
check "code delivered by SMS" "$(echo -n "$CODE" | wc -c | tr -d ' ')" "6"
post buyer /profile.php "action=verify_payout&code=$CODE" >/dev/null
check "right code confirms the wallet" "$(SQL "SELECT payout_verified_at IS NOT NULL FROM users WHERE id=$BUYER")" "1"
check "still held during the 24-hour cooling-off" "$("$PHP" -r 'require "includes/bootstrap.php"; $u = db()->query("SELECT * FROM users WHERE id='"$BUYER"'")->fetch(); echo payout_hold_reason($u) === null ? "send" : "hold";')" "hold"

echo "== 4. Held payouts wait for an admin"
SQL "UPDATE users SET payout_changed_at = NOW() WHERE email='farmer@agriplex.test'"
O=$(make_order 1 10 7.50 farmer)
pay_web $O
post farmer "/order.php?id=$O" "action=dispatch" >/dev/null
post buyer "/order.php?id=$O" "action=confirm" >/dev/null
check "seller payout not auto-sent, reason recorded" "$(SQL "SELECT CONCAT(status,'/',hold_reason LIKE 'Payout details changed%') FROM payouts WHERE order_id=$O AND type='seller_payout'")" "pending/1"
check "admin sees why it is held" "$(get admin '/admin/payouts.php?status=pending' | grep -c 'Held: Payout details changed')" "1"
PO=$(SQL "SELECT id FROM payouts WHERE order_id=$O AND type='seller_payout'")
login admin2 admin2@agriplex.test
post admin /admin/payouts.php "payout_id=$PO&action=approve" >/dev/null
post admin2 /admin/payouts.php "payout_id=$PO&action=paid&reference=MP261128.0001.B00001&note=Called+Tendai+on+0770000002" >/dev/null
check "admin confirmation is logged" "$(SQL "SELECT COUNT(*) FROM admin_actions WHERE action='payout.confirm_sent' AND target_id=$PO")" "1"

echo "== 5. New phone numbers need a code before they can log in"
post buyer /profile.php "name=Farai+Ndlovu&organization=Harare+Fresh+Produce+Traders&phone=0772223334&district=Harare&state=Harare&payout_method=ecocash&payout_account=0771112223&payout_name=Farai+Ndlovu" >/dev/null
check "login number not switched yet" "$(SQL "SELECT CONCAT(phone,'/',login_phone) FROM users WHERE id=$BUYER")" "0772223334/0770000004"
check "cannot log in with the unconfirmed number" "$(login_url p 0772223334 | grep -c dashboard)" "0"
CODE=$(code_for 0772223334)
post buyer /profile.php "action=verify_phone&code=$CODE" >/dev/null
check "code switches the login number" "$(SQL "SELECT login_phone FROM users WHERE id=$BUYER")" "0772223334"
rm -f "$D/p"
check "log in with the confirmed number" "$(login_url p 0772223334 | grep -c dashboard)" "1"
t=$(tok new /register.php)
printf '%s' "_csrf=$t&role=buyer&name=Test+Buyer&email=tb%40agriplex.test&phone=0773334445&district=Harare&state=Harare&password=Agriplex%40123&password_confirm=Agriplex%40123" | curl -s -b "$D/new" -c "$D/new" -o /dev/null -d @- "$B/register.php"
check "self-registration: phone login off until confirmed" "$(SQL "SELECT CONCAT(IFNULL(login_phone,'none'),'/',(SELECT COUNT(*) FROM phone_codes WHERE user_id=users.id AND purpose='phone')) FROM users WHERE email='tb@agriplex.test'")" "none/1"

echo "== 6. Seller verification and the audit log"
FARMER2=$(SQL "SELECT id FROM users WHERE email='farmer2@agriplex.test'")
r=$(post admin /admin/users.php "user_id=$FARMER2&verify=identity&verification_note=" >/dev/null; SQL "SELECT verified_at IS NULL FROM users WHERE id=$FARMER2")
check "verification needs a note of what was checked" "$r" "1"
post admin /admin/users.php "user_id=$FARMER2&verify=identity&verification_note=National+ID+seen+in+person" >/dev/null
check "seller marked verified by admin" "$(SQL "SELECT CONCAT(verified_at IS NOT NULL,'/',verification_note) FROM users WHERE id=$FARMER2")" "1/National ID seen in person"
check "verified badge on that seller's listings" "$(curl -s "$B/listings.php" | grep -c '✓ Verified')" "3"
check "verified badge on the listing page" "$(curl -s "$B/listing.php?id=4" | grep -c 'Verified seller')" "1"
post admin /admin/users.php "user_id=$FARMER2&status=suspended" >/dev/null
check "suspension and verification logged" "$(SQL "SELECT GROUP_CONCAT(action ORDER BY id) FROM admin_actions WHERE target_type='user' AND target_id=$FARMER2")" "user.verify_identity,user.suspend"
check "audit log page lists them" "$(get admin /admin/audit.php | grep -c 'user.suspend')" "1"
check "non-admins cannot open the audit log" "$(curl -s -b "$D/farmer" -o /dev/null -w '%{http_code}' "$B/admin/audit.php")" "403"

echo "== 7. Headers and production checks"
H=$(curl -s -D - -o /dev/null "$B/")
check "Content-Security-Policy sent" "$(has "$H" "Content-Security-Policy: default-src 'self'; script-src 'self'")" "1"
check "no inline event handlers left" "$(curl -s "$B/prices.php" | grep -c 'onchange=')" "0"
OUT=$(AGRIPLEX_ENV=production "$PHP" "$APP/cron/daily.php" 2>&1); RC=$?
check "production refuses unsafe settings" "$RC" "1"
check "it names the problems" "$(has "$OUT" 'sandbox mode') $(has "$OUT" 'root user') $(has "$OUT" 'AI service token') $(has "$OUT" 'log file')" "1 1 1 1"
check "development still runs" "$("$PHP" "$APP/cron/daily.php" >/dev/null 2>&1; echo $?)" "0"

echo "== 8. Reminder before automatic release"
SQL "UPDATE users SET payout_changed_at = NULL WHERE email='farmer@agriplex.test'"
O=$(make_order 2 200 0.45 farmer)
pay_web $O
post farmer "/order.php?id=$O" "action=dispatch" >/dev/null
post farmer "/order.php?id=$O" "action=mark_delivered" >/dev/null
SQL "UPDATE orders SET auto_confirm_at = NOW() - INTERVAL 1 HOUR WHERE id=$O"
"$PHP" "$APP/cron/auto_confirm.php" >/dev/null
check "overdue order without a reminder is not released" "$(SQL "SELECT status FROM orders WHERE id=$O")" "delivered"
check "buyer reminded and release moved 12 hours out" "$(SQL "SELECT CONCAT(confirm_reminded_at IS NOT NULL,'/',auto_confirm_at >= NOW() + INTERVAL 11 HOUR) FROM orders WHERE id=$O")" "1/1"
check "reminder notification sent" "$(SQL "SELECT COUNT(*) FROM notifications WHERE user_id=$BUYER AND event='confirm_reminder' AND link LIKE '%id=$O'")" "1"
"$PHP" "$APP/cron/auto_confirm.php" >/dev/null
check "only one reminder" "$(SQL "SELECT COUNT(*) FROM notifications WHERE user_id=$BUYER AND event='confirm_reminder' AND link LIKE '%id=$O'")" "1"
SQL "UPDATE orders SET confirm_reminded_at = NOW() - INTERVAL 13 HOUR, auto_confirm_at = NOW() - INTERVAL 1 MINUTE WHERE id=$O"
"$PHP" "$APP/cron/auto_confirm.php" >/dev/null
check "released after the notice period" "$(SQL "SELECT status FROM orders WHERE id=$O")" "settled"

finish
