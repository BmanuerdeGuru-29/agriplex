#!/bin/bash
# Product and operations fixes: password reset by SMS, sign-up without email,
# message log privacy, USSD and SMS menus, offline pages, payout batches,
# health check and error pages. Does not need the AI service.
# Run through tests/run.sh, which reinstalls the demo database first.
source "$(dirname "$0")/../lib.sh"

code_for() { grep -F "to $(masked "$1"):" "$(msglog)" | grep -o 'code: [0-9]\{6\}' | tail -1 | grep -o '[0-9]\{6\}'; }
send_queue() { "$PHP" cron/send_messages.php >/dev/null; }

echo "== 1. Sign up with a mobile number only"
reg() { local t; t=$(tok "$1" /register.php); printf '%s' "_csrf=$t&role=farmer&name=Rudo+Chari&email=$2&phone=$3&district=Mutoko&state=Mashonaland+East&password=Agriplex%40123&password_confirm=Agriplex%40123" | curl -s -b "$D/$1" -c "$D/$1" -o /dev/null -w '%{redirect_url}' -d @- "$B/register.php"; }
check "no email and no phone refused" "$(t=$(tok n0 /register.php); printf '%s' "_csrf=$t&role=farmer&name=X+Y&district=Mutoko&state=East&password=Agriplex%40123&password_confirm=Agriplex%40123" | curl -s -b "$D/n0" -c "$D/n0" -d @- "$B/register.php" | grep -c 'Enter a Zimbabwean mobile number')" "1"
check "phone-only sign-up goes to number confirmation" "$(reg n1 '' 0773330010 | grep -c '/profile.php')" "1"
check "account has no email, number not yet a login" "$(SQL "SELECT CONCAT(IFNULL(email,'none'),'/',IFNULL(login_phone,'none')) FROM users WHERE phone='0773330010'")" "none/none"
send_queue
post n1 /profile.php "action=verify_phone&code=$(code_for 0773330010)" >/dev/null
check "code makes the number a login" "$(SQL "SELECT login_phone FROM users WHERE phone='0773330010'")" "0773330010"
rm -f "$D/n2"
check "logs in with the number" "$(login_url n2 0773330010 | grep -c dashboard)" "1"
check "same number cannot sign up twice" "$(t=$(tok n3 /register.php); printf '%s' "_csrf=$t&role=buyer&name=Copy+Cat&phone=0773330010&district=Harare&state=Harare&password=Agriplex%40123&password_confirm=Agriplex%40123" | curl -s -b "$D/n3" -c "$D/n3" -d @- "$B/register.php" | grep -c 'already has an account')" "1"

echo "== 2. Password reset by SMS code"
login old buyer@agriplex.test
check "login page links to reset" "$(curl -s "$B/login.php" | grep -c 'reset.php')" "1"
R=$(post r1 /reset.php "action=start&identifier=0770000004")
check "code sent to the account's number" "$(SQL "SELECT COUNT(*) FROM phone_codes WHERE user_id=4 AND purpose='reset'")" "1"
U=$(get r1 /reset.php)
check "same answer whether or not the account exists" "$(post r2 /reset.php "action=start&identifier=0779999999" >/dev/null; get r2 /reset.php | grep -c 'If that matches an account')$(has "$U" 'If that matches an account')" "11"
send_queue
CODE=$(code_for 0770000004)
check "wrong code refused" "$(postbody r1 /reset.php "action=finish&code=000000&password=NewPass%40456&password_confirm=NewPass%40456" | grep -c 'not correct')" "1"
check "unknown account behaves like a wrong code" "$(postbody r2 /reset.php "action=finish&code=$CODE&password=NewPass%40456&password_confirm=NewPass%40456" | grep -c 'not correct')" "1"
check "right code resets the password" "$(post r1 /reset.php "action=finish&code=$CODE&password=NewPass%40456&password_confirm=NewPass%40456" | grep -c '/login.php')" "1"
check "other sessions signed out" "$(curl -s -b "$D/old" -o /dev/null -w '%{redirect_url}' "$B/orders.php" | grep -c '/login.php')" "1"
check "old password no longer works" "$(rm -f "$D/o2"; login_url o2 buyer@agriplex.test | grep -c dashboard)" "0"
check "new password works" "$(rm -f "$D/o3"; login_url o3 buyer@agriplex.test 'NewPass%40456' | grep -c dashboard)" "1"
check "owner told by SMS and in the app" "$(SQL "SELECT COUNT(*) FROM notifications WHERE user_id=4 AND event='password_changed'")" "1"
check "code used up" "$(SQL "SELECT COUNT(*) FROM phone_codes WHERE user_id=4 AND purpose='reset' AND used_at IS NOT NULL")" "1"
SQL "UPDATE users SET password_hash=(SELECT password_hash FROM (SELECT password_hash FROM users WHERE id=2) x) WHERE id=4"

echo "== 3. Message data kept private"
check "numbers masked in the log" "$(grep -cF '+263770000004' "$(msglog)")$(grep -cF "$(masked 0770000004)" "$(msglog)" | grep -c '^[1-9]')" "01"
check "codes blanked in the database once sent" "$(SQL "SELECT CONCAT(SUM(body LIKE '%code: ******%') > 0, '/', SUM(body REGEXP 'code: [0-9]{6}')) FROM outbound_messages WHERE status='sent'")" "1/0"
send_queue
SQL "UPDATE outbound_messages SET created_at = NOW() - INTERVAL 40 DAY"
touch -d '20 days ago' "$STORE/logs/messages-2000-01-01.log"
"$PHP" cron/daily.php >/dev/null
check "old message text and numbers removed" "$(SQL "SELECT COUNT(*) FROM outbound_messages WHERE body <> '[removed]' OR to_number NOT LIKE '%***%'")" "0"
check "old log files deleted" "$(ls "$STORE/logs" | grep -c 2000-01-01)" "0"

echo "== 4. USSD and SMS menus"
check "USSD off without a secret" "$(curl -s -o /dev/null -w '%{http_code}' -d 'phoneNumber=%2B263770000002&text=' "$B/ussd.php")" "404"
local_config "<?php return ['ussd' => ['secret' => 'ussd-test-secret'], 'messaging' => ['twilio' => ['auth_token' => 'twilio-test-token']]];"
ussd() { curl -s --data-urlencode "phoneNumber=$1" --data-urlencode "text=$2" -d sessionId=s1 -d 'serviceCode=*384*1%23' "$B/ussd.php?key=ussd-test-secret"; }
check "wrong key refused" "$(curl -s -o /dev/null -w '%{http_code}' -d 'text=' "$B/ussd.php?key=nope")" "404"
check "main menu greets the farmer" "$(ussd +263770000002 '' | head -1)" "CON Agriplex - Tendai"
check "market prices" "$(ussd +263770000002 '1' | head -c 3)" "END"
check "sell: choose crop" "$(ussd +263770000002 '4' | grep -c '1. Maize')" "1"
check "sell: confirm" "$(ussd +263770000002 '4*1*50*2*9')" "$(printf 'CON Sell 50 bag Maize at US$9.00/bag?\n1. Yes\n2. No')"
BEFORE=$(SQL "SELECT COUNT(*) FROM listings")
check "sell: listing posted" "$(ussd +263770000002 '4*1*50*2*9*1' | grep -c 'is live')" "1"
check "listing has the farmer's details" "$(SQL "SELECT CONCAT(l.seller_id,'/',c.name,'/',l.quantity_available,'/',l.unit,'/',l.price_per_unit,'/',l.district) FROM listings l JOIN crops c ON c.id=l.crop_id ORDER BY l.id DESC LIMIT 1")" "2/Maize/50.00/bag/9.00/$(SQL "SELECT district FROM users WHERE id=2")"
check "buyers cannot sell" "$(ussd +263770000004 '4' | grep -c 'Only farmer accounts')" "1"
check "unknown numbers told to register" "$(ussd +263779990000 '2' | grep -c 'not registered')" "1"
check "Shona speakers get Shona menus" "$(ussd +263770000008 '' | grep -c 'Mitengo yemusika')" "1"
sms() { # from, body, [signature]
  local sig=${3:-$("$PHP" -r 'echo base64_encode(hash_hmac("sha1", $argv[1] . "Body" . $argv[3] . "From" . $argv[2], "twilio-test-token", true));' "$B/webhooks/sms.php" "$1" "$2")}
  curl -s -H "X-Twilio-Signature: $sig" --data-urlencode "From=$1" --data-urlencode "Body=$2" "$B/webhooks/sms.php"
}
check "unsigned SMS webhook refused" "$(curl -s -o /dev/null -w '%{http_code}' -d 'From=%2B263770000004&Body=HELP' "$B/webhooks/sms.php")" "403"
check "PRICES keyword answered in TwiML" "$(sms +263770000004 'prices maize' | grep -c '<Response><Message>Maize')" "1"
check "ORDERS keyword" "$(sms +263770000004 'ORDERS' | grep -c '<Message>')" "1"
sms +263770000004 'STOP' >/dev/null
check "STOP turns SMS alerts off" "$(SQL "SELECT notify_sms FROM users WHERE id=4")" "0"
sms +263770000004 'START' >/dev/null
check "START turns them back on" "$(SQL "SELECT notify_sms FROM users WHERE id=4")" "1"
clear_local_config

echo "== 5. Offline pages"
check "service worker served as JavaScript" "$(curl -s -o /dev/null -w '%{http_code} %{content_type}' "$B/sw.js" | cut -d';' -f1)" "200 application/javascript"
check "offline page available" "$(curl -s "$B/offline.html" | grep -c '<h1>You are offline')" "1"
check "pages register the service worker" "$(curl -s "$B/" | grep -c 'data-sw=')" "1"
login lo farmer@agriplex.test
check "logging out clears saved pages" "$(t=$(tok lo /dashboard.php); curl -s -b "$D/lo" -D - -o /dev/null -d "_csrf=$t" "$B/logout.php" | grep -ci '^clear-site-data: "cache"')" "1"

echo "== 6. Payout batches"
login a1 admin@agriplex.test; login a2 admin2@agriplex.test; login buyer buyer@agriplex.test; login farmer farmer@agriplex.test
post buyer "/listing.php?id=1" "price=7.50&quantity=10&grade=A" >/dev/null
N=$(SQL "SELECT MAX(id) FROM negotiations"); post farmer "/negotiation.php?id=$N" "action=accept" >/dev/null
O=$(SQL "SELECT id FROM orders WHERE negotiation_id=$N")
post buyer "/order.php?id=$O" "action=pay&delivery_address=Harare&method=web" >/dev/null
REF=$(SQL "SELECT provider_ref FROM payments WHERE order_id=$O"); post buyer "/pay/sandbox.php?ref=$REF" "outcome=success" >/dev/null
for amt in 30.00 45.50 12.25; do
  SQL "INSERT INTO payouts (payment_id, order_id, recipient_id, type, amount, method, destination, status) SELECT id, order_id, 2, 'seller_payout', $amt, 'ecocash', 'EcoCash 0770000002', 'pending' FROM payments WHERE order_id=$O"
done
IDS=$(SQL "SELECT GROUP_CONCAT(CONCAT('ids[]=', id) SEPARATOR '&') FROM payouts WHERE status='pending' AND method='ecocash'")
post a1 /admin/payouts.php "action=approve_selected&$IDS" >/dev/null
check "three approved with one action" "$(SQL "SELECT COUNT(*) FROM payouts WHERE status='pending' AND approved_by=1")" "3"
check "approver cannot batch their own approvals" "$(post a1 /admin/payout_batches.php "action=create&method=ecocash" >/dev/null; SQL "SELECT COUNT(*) FROM payout_batches")" "0"
post a2 /admin/payout_batches.php "action=create&method=ecocash" >/dev/null
BID=$(SQL "SELECT MAX(id) FROM payout_batches")
check "second admin creates the batch" "$(SQL "SELECT CONCAT(payout_count,'/',total_amount,'/',created_by) FROM payout_batches WHERE id=$BID")" "3/87.75/9"
SQL "UPDATE users SET payout_name='=HYPERLINK(1)' WHERE id=2"
CSV=$(get a2 "/admin/payout_batches.php?id=$BID&download=1")
SQL "UPDATE users SET payout_name='Tendai Moyo' WHERE id=2"
check "CSV has a line per payout with the number" "$(grep -c '"0770000002",' <<< "$CSV")" "3"
check "spreadsheet formulas neutralised" "$(grep -c "\"'=HYPERLINK(1)\"" <<< "$CSV")/$(grep -c '"=HYPERLINK' <<< "$CSV")" "3/0"
P1=$(SQL "SELECT MIN(id) FROM payouts WHERE batch_id=$BID"); P2=$((P1 + 1)); P3=$((P1 + 2))
printf 'Reference,Status,Transaction ID,Note\nAGP%s,paid,MP261129.1.A,\nAGP%s,failed,,Wrong number\nAGP999999,paid,X,\n' "$P1" "$P2" > "$S/results.csv"
t=$(tok a2 "/admin/payout_batches.php?id=$BID")
curl -s -b "$D/a2" -o /dev/null -F "_csrf=$t" -F action=results -F "results=@$S/results.csv" "$B/admin/payout_batches.php?id=$BID"
check "results applied: sent, failed, unknown skipped" "$(SQL "SELECT GROUP_CONCAT(CONCAT(status,':',IFNULL(reference,'-')) ORDER BY id) FROM payouts WHERE id IN ($P1,$P2,$P3)")" "paid:MP261129.1.A,failed:-,pending:-"
check "failed payout leaves the batch and needs approval again" "$(SQL "SELECT CONCAT(IFNULL(batch_id,'none'),'/',IFNULL(approved_by,'none')) FROM payouts WHERE id=$P2")" "none/none"
post a2 "/admin/payout_batches.php?id=$BID" "action=complete&reference=ECOBULK-77" >/dev/null
check "rest marked sent with the batch reference" "$(SQL "SELECT CONCAT(status,'/',reference) FROM payouts WHERE id=$P3")" "paid/ECOBULK-77/AGP$P3"
check "batch completed" "$(SQL "SELECT status FROM payout_batches WHERE id=$BID")" "completed"
check "batch actions in the audit log" "$(SQL "SELECT COUNT(*) FROM admin_actions WHERE action IN ('payout.batch_create','payout.batch_download')")" "2"

echo "== 7. Health check and error pages"
check "unhealthy before the scheduled jobs have run" "$(curl -s -o /dev/null -w '%{http_code}' "$B/health.php")" "503"
for job in send_messages auto_confirm daily; do "$PHP" "cron/$job.php" >/dev/null; done
"$PHP" cron/ai_worker.php --once >/dev/null
check "healthy once they have" "$(curl -s -w ' %{http_code}' "$B/health.php" | tr -d ' \n')" "{\"status\":\"ok\"}200"
check "details hidden without the key" "$(curl -s "$B/health.php" | grep -c checks)" "0"
local_config "<?php return ['monitoring' => ['health_key' => 'health-test-key']];"
check "details shown with the key" "$(curl -s "$B/health.php?key=health-test-key" | grep -c '"cron_daily"')" "1"
local_config "<?php return ['db' => ['password' => 'wrong-password']];"
R=$(curl -s -w '\n%{http_code}' "$B/")
REFNO=$(grep -o '<strong>[0-9A-F]\{8\}</strong>' <<< "$R" | sed 's/<[^>]*>//g')
check "friendly error page with a reference" "$(tail -1 <<< "$R")/$(grep -c 'Sorry, something went wrong' <<< "$R")" "500/1"
check "error logged under that reference" "$(grep -c "ref ${REFNO:-none}" "$STORE"/logs/errors-*.log)" "1"
check "no database details shown to the visitor" "$(grep -ci 'SQLSTATE\|Access denied' <<< "$R")" "0"
clear_local_config

finish
