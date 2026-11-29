#!/bin/bash
# Fixes for the medium audit findings: unpaid orders expire, rate limits,
# cleaned and resized photos, queued AI checks, money in whole cents and
# session timeouts. Does not need the AI service.
# Run through tests/run.sh, which reinstalls the demo database first.
source "$(dirname "$0")/../lib.sh"

login buyer buyer@agriplex.test; login farmer farmer@agriplex.test

# Agree an order on listing 1 (price per crate, quantity). Prints the order id.
agree() {
  post buyer "/listing.php?id=1" "price=$1&quantity=$2&grade=A" >/dev/null
  local n; n=$(SQL "SELECT MAX(id) FROM negotiations")
  post farmer "/negotiation.php?id=$n" "action=accept" >/dev/null
  SQL "SELECT id FROM orders WHERE negotiation_id=$n"
}
stock() { SQL "SELECT quantity_available FROM listings WHERE id=1"; }

echo "== 1. Unpaid orders expire and return their stock"
BEFORE=$(stock)
O=$(agree 7.50 10)
check "order has a payment deadline about 48 hours away" "$(SQL "SELECT TIMESTAMPDIFF(HOUR, NOW(), pay_by) BETWEEN 47 AND 48 FROM orders WHERE id=$O")" "1"
check "stock reserved" "$(stock)" "$(SQL "SELECT $BEFORE - 10")"
check "order page shows the deadline" "$(get buyer "/order.php?id=$O" | grep -c 'goes back on sale')" "1"
SQL "UPDATE orders SET pay_by = NOW() + INTERVAL 5 HOUR WHERE id=$O"
"$PHP" cron/auto_confirm.php >/dev/null
check "buyer reminded before the deadline" "$(SQL "SELECT COUNT(*) FROM notifications WHERE user_id=4 AND event='pay_reminder' AND link LIKE '%id=$O'")" "1"
"$PHP" cron/auto_confirm.php >/dev/null
check "reminded only once" "$(SQL "SELECT COUNT(*) FROM notifications WHERE user_id=4 AND event='pay_reminder' AND link LIKE '%id=$O'")" "1"
SQL "UPDATE orders SET pay_by = NOW() - INTERVAL 1 MINUTE WHERE id=$O"
"$PHP" cron/auto_confirm.php >/dev/null
check "cancelled after the deadline" "$(SQL "SELECT status FROM orders WHERE id=$O")" "cancelled"
check "stock returned" "$(stock)" "$BEFORE"
check "both sides told" "$(SQL "SELECT GROUP_CONCAT(event ORDER BY event) FROM notifications WHERE event LIKE 'order_expired%' AND link LIKE '%id=$O'")" "order_expired,order_expired_seller"
check "history says why" "$(SQL "SELECT COUNT(*) FROM order_status_history WHERE order_id=$O AND to_status='cancelled' AND note LIKE 'Not paid within 48 hours%'")" "1"

O2=$(agree 7.50 10)
post buyer "/order.php?id=$O2" "action=pay&delivery_address=Harare&method=web" >/dev/null
SQL "UPDATE orders SET pay_by = NOW() - INTERVAL 1 MINUTE WHERE id=$O2"
"$PHP" cron/auto_confirm.php >/dev/null
check "checkout in progress gets a grace period" "$(SQL "SELECT status FROM orders WHERE id=$O2")" "agreed"
SQL "UPDATE payments SET created_at = NOW() - INTERVAL 1 HOUR WHERE order_id=$O2"
"$PHP" cron/auto_confirm.php >/dev/null
check "then cancelled" "$(SQL "SELECT status FROM orders WHERE id=$O2")" "cancelled"
REF=$(SQL "SELECT provider_ref FROM payments WHERE order_id=$O2")
post buyer "/pay/sandbox.php?ref=$REF" "outcome=success" >/dev/null
check "late payment is refunded automatically" "$(SQL "SELECT CONCAT(p.status,'/',(SELECT type FROM payouts WHERE payment_id=p.id)) FROM payments p WHERE order_id=$O2")" "refunded/buyer_refund"

echo "== 2. Rate limits"
local_config "<?php return ['limits' => ['offer' => ['user' => [2, 60]], 'register' => ['ip' => [1, 60]], 'post' => ['user' => [40, 60]], 'sms' => ['user' => [1, 1440]]]];"
SQL "DELETE FROM rate_events"
SQL "UPDATE negotiations SET status='cancelled' WHERE status='open'"
post buyer "/listing.php?id=2" "price=0.45&quantity=100&grade=A" >/dev/null
post buyer "/listing.php?id=3" "price=2&quantity=10&grade=A" >/dev/null
check "offers allowed under the limit" "$(SQL "SELECT COUNT(*) FROM negotiations WHERE status='open'")" "2"
check "third offer in an hour refused" "$(postbody buyer "/listing.php?id=4" "price=9&quantity=20&grade=A" | grep -c 'a lot of offers')" "1"
check "nothing created" "$(SQL "SELECT COUNT(*) FROM negotiations WHERE status='open'")" "2"
reg() { local t; t=$(tok "$1" /register.php); printf '%s' "_csrf=$t&role=buyer&name=Rate+Test&email=$2%40agriplex.test&phone=$3&district=Harare&state=Harare&password=Agriplex%40123&password_confirm=Agriplex%40123" | curl -s -b "$D/$1" -c "$D/$1" -d @- "$B/register.php"; }
reg r1 rate1 0773330001 >/dev/null
check "first sign-up from this connection works" "$(SQL "SELECT COUNT(*) FROM users WHERE email='rate1@agriplex.test'")" "1"
check "next sign-up from the same connection refused" "$(reg r2 rate2 0773330002 | grep -c 'Too many accounts')" "1"
check "no second account" "$(SQL "SELECT COUNT(*) FROM users WHERE email='rate2@agriplex.test'")" "0"
SQL "DELETE FROM outbound_messages"
"$PHP" -r 'require "includes/bootstrap.php"; notify(4, "order_cancelled", ["order" => 1]); notify(4, "order_cancelled", ["order" => 2]);'
check "SMS capped per user per day; alerts still in the app" "$(SQL "SELECT CONCAT((SELECT COUNT(*) FROM outbound_messages WHERE user_id=4),'/',(SELECT COUNT(*) FROM notifications WHERE user_id=4 AND event='order_cancelled' AND message LIKE '%#2 %'))")" "1/1"
SQL "DELETE FROM rate_events WHERE action='post'"
for i in $(seq 1 40); do postto farmer /notifications.php /notifications.php "action=read_all" >/dev/null; done
check "too many forms from one account: 429" "$(postto farmer /notifications.php /notifications.php "action=read_all" | cut -d' ' -f1)" "429"
check "other accounts unaffected" "$(postto buyer /notifications.php /notifications.php "action=read_all" | cut -d' ' -f1)" "302"
clear_local_config
SQL "DELETE FROM rate_events"

echo "== 3. Photos are cleaned and resized"
python -W ignore -c "
from PIL import Image
im = Image.new('RGB', (3000, 2000), (180, 40, 40))
im.paste((40, 160, 60), (0, 0, 1500, 2000))
ex = Image.Exif()
ex[0x0112] = 6                       # orientation: rotate 90 degrees
ex[0x010E] = 'SECRET-FARM-LOCATION'  # description
try:
    ex[0x8825] = {1: 'S', 2: (17.0, 49.0, 0.0), 3: 'E', 4: (31.0, 3.0, 0.0)}  # GPS
except Exception:
    pass
im.save(r'$S/gps.jpg', quality=95, exif=ex)
"
check "test photo carries location data" "$(grep -c 'SECRET-FARM-LOCATION' "$S/gps.jpg")" "1"
t=$(tok farmer /listing_edit.php)
curl -s -b "$D/farmer" -o /dev/null -F "_csrf=$t" -F crop_id=1 -F "title=Photo test" -F unit=crate -F quantity_total=10 -F min_order_qty=1 -F price_per_unit=7 -F quality_grade=A -F district=Mutoko -F "state=Mashonaland East" -F status=active -F "photo=@$S/gps.jpg" "$B/listing_edit.php"
P=$(SQL "SELECT photo_path FROM listings WHERE title='Photo test'")
F="$APP/public/uploads/listings/$P"
check "saved as WebP" "${P##*.}" "webp"
check "metadata removed" "$(grep -c -e 'SECRET-FARM-LOCATION' -e 'Exif' "$F")" "0"
check "turned upright and shrunk to 1280 px" "$("$PHP" -r '$s = getimagesize($argv[1]); echo $s[0], "x", $s[1];' "$F")" "853x1280"
check "much smaller than the upload" "$("$PHP" -r 'echo filesize($argv[1]) * 5 < filesize($argv[2]) ? "yes" : "no";' "$F" "$S/gps.jpg")" "yes"
check "small version for listing cards" "$("$PHP" -r '$s = getimagesize(str_replace(".webp", "-t.webp", $argv[1])); echo max($s[0], $s[1]);' "$F")" "480"
check "cards use the small version" "$(get buyer /listings.php | grep -c "${P%.webp}-t.webp")" "1"
printf 'P5\n100000 100000\n255\n' > "$S/huge.pgm"
"$PHP" -r '$i = imagecreatetruecolor(10, 10); imagepng($i, $argv[1]);' "$S/tiny.png"
"$PHP" -r '$d = file_get_contents($argv[1]); $d = substr_replace($d, pack("NN", 9000, 9000), 16, 8); file_put_contents($argv[2], $d);' "$S/tiny.png" "$S/bomb.png"
t=$(tok farmer /listing_edit.php)
R=$(curl -s -b "$D/farmer" -F "_csrf=$t" -F crop_id=1 -F "title=Bomb test" -F unit=crate -F quantity_total=10 -F min_order_qty=1 -F price_per_unit=7 -F quality_grade=A -F district=Mutoko -F "state=Mashonaland East" -F status=active -F "photo=@$S/bomb.png" "$B/listing_edit.php")
check "image claiming 81 megapixels refused" "$(SQL "SELECT COUNT(*) FROM listings WHERE title='Bomb test'")" "0"

echo "== 4. AI checks are queued, not run inside the page"
local_config "<?php return ['ai' => ['url' => 'http://127.0.0.1:8099']];"
L=$(SQL "SELECT id FROM listings WHERE title='Photo test'")
check "listing photo check queued" "$(SQL "SELECT CONCAT(kind,'/',photo_area,'/',status) FROM ai_jobs WHERE links LIKE '%\"listing_id\":$L}%'")" "grade/listing/queued"
python -W ignore -c "from PIL import Image; Image.new('RGB', (300, 300), (60, 140, 60)).save(r'$S/leaf.jpg')"
T0=$(date +%s)
t=$(tok farmer /crop_doctor.php)
W=$(curl -s -b "$D/farmer" -L -F "_csrf=$t" -F crop=Tomato -F "photo=@$S/leaf.jpg" "$B/crop_doctor.php")
check "crop doctor answers at once with 'checking'" "$(has "$W" 'Checking your photo')$(( $(date +%s) - T0 < 5 ))" "11"
check "page refreshes itself while waiting" "$(curl -s -b "$D/farmer" -D - -o /dev/null "$B/crop_doctor.php?job=$(SQL "SELECT MAX(id) FROM ai_jobs")" | grep -ci '^refresh: 4')" "1"
ai_work
check "service down: retried later, not failed" "$(SQL "SELECT CONCAT(status,'/',attempts) FROM ai_jobs ORDER BY id DESC LIMIT 1")" "queued/1"
ai_work
check "retry waits a minute" "$(SQL "SELECT attempts FROM ai_jobs ORDER BY id DESC LIMIT 1")" "1"
clear_local_config
local_config "<?php return ['limits' => ['ai' => ['user' => [3, 60]]]];"
SQL "DELETE FROM rate_events"
for i in 1 2 3; do doctor farmer Tomato "$S/leaf.jpg" >/dev/null; done
check "AI checks limited per user" "$(doctor farmer Tomato "$S/leaf.jpg" | grep -c 'a lot of checks')" "1"
clear_local_config

echo "== 5. Money in whole cents"
check "amounts parsed exactly" "$("$PHP" -r 'require "includes/bootstrap.php"; echo to_cents("12.5"), ",", to_cents("1.005"), ",", to_cents(0.1 + 0.2), ",", money_sum("0.10", "0.20"), ",", cents_percent(1999, 2.5), ",", money("1234567.5");')" "1250,101,30,0.30,50,US\$1,234,567.50"
O3=$(agree 7.33 35)
check "total and fee to the cent (7.33 x 35, 2% fee)" "$(SQL "SELECT CONCAT(total_amount,'/',platform_fee) FROM orders WHERE id=$O3")" "256.55/5.13"
post buyer "/order.php?id=$O3" "action=pay&delivery_address=Harare&method=web" >/dev/null
check "buyer charged goods plus fee exactly" "$(SQL "SELECT amount FROM payments WHERE order_id=$O3")" "261.68"

echo "== 6. Sessions time out"
SAVE=$("$PHP" -r 'echo ini_get("session.save_path");')
sid() { grep agriplex_sid "$D/$1" | awk '{print $7}'; }
age_session() { sed -i "s/last_seen|i:[0-9]*;/last_seen|i:$(( $(date +%s) - $2 ));/" "$SAVE/sess_$(sid "$1")"; }
login admin admin@agriplex.test
check "admin signed in" "$(curl -s -b "$D/admin" -o /dev/null -w '%{http_code}' "$B/admin/index.php")" "200"
age_session admin 1900
check "admin signed out after 30 idle minutes" "$(curl -s -b "$D/admin" -c "$D/admin" -o /dev/null -w '%{redirect_url}' "$B/admin/index.php" | grep -c '/login.php')" "1"
check "told why" "$(get admin /login.php | grep -c 'inactive for a while')" "1"
age_session buyer 1900
check "buyer still signed in after 30 minutes" "$(curl -s -b "$D/buyer" -o /dev/null -w '%{http_code}' "$B/orders.php")" "200"
age_session buyer $(( 13 * 3600 ))
check "buyer signed out after 12 idle hours" "$(curl -s -b "$D/buyer" -o /dev/null -w '%{redirect_url}' "$B/orders.php" | grep -c '/login.php')" "1"
login buyer buyer@agriplex.test
sed -i "s/login_at|i:[0-9]*;/login_at|i:$(( $(date +%s) - 8 * 86400 ));/" "$SAVE/sess_$(sid buyer)"
check "any session ends after 7 days" "$(curl -s -b "$D/buyer" -o /dev/null -w '%{redirect_url}' "$B/orders.php" | grep -c '/login.php')" "1"

finish
