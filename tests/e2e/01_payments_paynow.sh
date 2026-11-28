#!/bin/bash
# Zimbabwe/USD locale, EcoCash and web payments, payouts, profile, payout queue, Paynow protocol (fake Paynow on :8001).
# Run through tests/run.sh, which reinstalls the demo database first.
source "$(dirname "$0")/../lib.sh"
make_order() {
  post buyer "/listing.php?id=$1" "price=$3&quantity=$2&grade=A" >/dev/null
  local n=$(SQL "SELECT MAX(id) FROM negotiations WHERE listing_id=$1")
  post $4 "/negotiation.php?id=$n" "action=accept" >/dev/null
  SQL "SELECT id FROM orders WHERE negotiation_id=$n"
}
# pay ORDER OUTCOME METHOD [PHONE]
pay() {
  local loc=$(post buyer "/order.php?id=$1" "action=pay&delivery_address=Mbare+Musika,+Harare&method=${3:-web}&phone=${4:-}" | cut -d' ' -f2)
  local ref=$(SQL "SELECT provider_ref FROM payments WHERE order_id=$1 ORDER BY id DESC LIMIT 1")
  post buyer "/pay/sandbox.php?ref=$ref" "outcome=$2" >/dev/null
  echo "$loc"
}

login buyer buyer@agriplex.test; login farmer farmer@agriplex.test; login farmer2 farmer2@agriplex.test; login admin admin@agriplex.test

echo "== 1. Locale"
check "prices shown in US\$" "$(curl -s "$B/listing.php?id=1" | grep -o 'US\$7.50' | head -1)" 'US$7.50'
check "province filter label" "$(curl -s "$B/listings.php" | grep -c '>Province')" "1"
check "Zimbabwe crops present" "$(SQL "SELECT COUNT(*) FROM crops WHERE name IN ('Rape (Covo)','Sugar Beans','Avocado')")" "3"
check "Indian-only crops removed" "$(SQL "SELECT COUNT(*) FROM crops WHERE name IN ('Turmeric','Pigeon Pea (Tur)')")" "0"

echo "== 2. EcoCash payment, delivery, payout"
O=$(make_order 1 20 7.50 farmer)
check "order total + 2% fee in USD" "$(SQL "SELECT CONCAT(total_amount,'/',platform_fee) FROM orders WHERE id=$O")" "150.00/3.00"
r=$(postbody buyer "/order.php?id=$O" "action=pay&delivery_address=Harare&method=ecocash&phone=12345" | grep -c 'EcoCash number to charge'); check "invalid EcoCash number rejected" "$r" "1"
LOC=$(pay $O success ecocash "+263 77 000 0004")
check "mobile payment goes to status page" "$(echo $LOC | grep -o '/pay/status.php')" "/pay/status.php"
check "payment held, phone normalised" "$(SQL "SELECT CONCAT(o.status,'/',p.status,'/',p.method,'/',p.phone,'/',p.currency) FROM orders o JOIN payments p ON p.order_id=o.id WHERE o.id=$O")" "paid/held/ecocash/0770000004/USD"
post farmer "/order.php?id=$O" "action=dispatch" >/dev/null
post buyer "/order.php?id=$O" "action=confirm" >/dev/null
check "seller payout created to EcoCash (sandbox: sent)" "$(SQL "SELECT CONCAT(type,'/',amount,'/',status,'/',method) FROM payouts WHERE order_id=$O")" "seller_payout/150.00/paid/ecocash"
check "payout destination snapshot" "$(SQL "SELECT destination FROM payouts WHERE order_id=$O")" "EcoCash 0770000002 · Tendai Moyo"

echo "== 3. Web checkout, refund goes to buyer's details; mobile refund to paying number"
O=$(make_order 4 20 9 farmer2)
pay $O success web >/dev/null
post farmer2 "/order.php?id=$O" "action=cancel&note=Frost+damage" >/dev/null
check "web payment refunded to buyer payout details" "$(SQL "SELECT CONCAT(type,'/',amount,'/',destination) FROM payouts WHERE order_id=$O")" "buyer_refund/183.60/EcoCash 0770000004 · Farai Ndlovu"
O=$(make_order 6 25 6 farmer2)
pay $O success onemoney 0710000099 >/dev/null
post farmer2 "/order.php?id=$O" "action=cancel" >/dev/null
check "mobile payment refunded to number that paid" "$(SQL "SELECT destination FROM payouts WHERE order_id=$O")" "OneMoney 0710000099 (number that paid)"

echo "== 4. Partial dispute creates two payouts"
O=$(make_order 2 200 0.45 farmer)
pay $O success web >/dev/null
post farmer "/order.php?id=$O" "action=dispatch" >/dev/null
post buyer "/order.php?id=$O" "action=dispute&reason=quantity&description=Only+150+kg+of+the+200+kg+arrived" >/dev/null
DSP=$(SQL "SELECT id FROM disputes WHERE order_id=$O")
post admin "/dispute.php?id=$DSP" "action=resolve&resolution=partial&refund_amount=22.50&note=50+kg+short+per+weighbridge" >/dev/null
check "refund 22.50 + seller 67.50" "$(SQL "SELECT GROUP_CONCAT(CONCAT(type,':',amount) ORDER BY CAST(type AS CHAR)) FROM payouts WHERE order_id=$O")" "buyer_refund:22.50,seller_payout:67.50"

echo "== 5. Profile and payout details"
check "farmer without payout details sees reminder" "$(SQL "UPDATE users SET payout_method=NULL, payout_account=NULL WHERE email='farmer2@agriplex.test'"; curl -s -b "$D/farmer2" "$B/dashboard.php" | grep -c 'Add your EcoCash')" "1"
r=$(postbody farmer2 /profile.php "name=Rudo+Chikore&phone=0710000003&district=Nyanga&state=Manicaland&payout_method=ecocash&payout_account=123&payout_name=Rudo" | grep -c 'Enter the EcoCash number'); check "invalid payout number rejected" "$r" "1"
post farmer2 /profile.php "name=Rudo+Chikore&phone=0710000003&district=Nyanga&state=Manicaland&payout_method=onemoney&payout_account=%2B263710000003&payout_name=Rudo+Chikore&payout_password=Agriplex%40123" >/dev/null
check "payout details saved and normalised" "$(SQL "SELECT CONCAT(payout_method,'/',payout_account) FROM users WHERE email='farmer2@agriplex.test'")" "onemoney/0710000003"

echo "== 6. Admin payout queue (manual payouts)"
SQL "INSERT INTO payouts (payment_id, order_id, recipient_id, type, amount, method, destination, status) SELECT p.id, p.order_id, o.seller_id, 'seller_payout', 10.00, 'ecocash', 'EcoCash 0770000002', 'pending' FROM payments p JOIN orders o ON o.id=p.order_id LIMIT 1"
PID=$(SQL "SELECT MAX(id) FROM payouts")
check "admin payouts page lists pending" "$(curl -s -b "$D/admin" "$B/admin/payouts.php" | grep -c "#$PID<br>")" "1"
login admin2 admin2@agriplex.test
r=$(postbody admin /admin/payouts.php "payout_id=$PID&action=paid&reference=x" ); check "reference required" "$(SQL "SELECT status FROM payouts WHERE id=$PID")" "pending"
r=$(post admin /admin/payouts.php "payout_id=$PID&action=paid&reference=MP261127.1234.A00001" >/dev/null; get admin /admin/payouts.php | grep -c 'needs approval from another admin'); check "cannot send before approval" "$r" "1"
post admin /admin/payouts.php "payout_id=$PID&action=approve" >/dev/null
check "first admin approves" "$(SQL "SELECT CONCAT(status,'/',approved_by=(SELECT id FROM users WHERE email='admin@agriplex.test')) FROM payouts WHERE id=$PID")" "pending/1"
r=$(post admin /admin/payouts.php "payout_id=$PID&action=paid&reference=MP261127.1234.A00001" >/dev/null; get admin /admin/payouts.php | grep -c 'so a different admin must send it'); check "approver cannot also send" "$r" "1"
post admin2 /admin/payouts.php "payout_id=$PID&action=failed&note=Wrong+number" >/dev/null
check "marked failed, approval cleared" "$(SQL "SELECT CONCAT(status,'/',approved_by IS NULL) FROM payouts WHERE id=$PID")" "failed/1"
post admin /admin/payouts.php "payout_id=$PID&action=approve" >/dev/null
post admin2 /admin/payouts.php "payout_id=$PID&action=paid&reference=MP261127.1234.A00001" >/dev/null
check "second admin marks sent with reference" "$(SQL "SELECT CONCAT(status,'/',reference,'/',completed_by<>approved_by) FROM payouts WHERE id=$PID")" "paid/MP261127.1234.A00001/1"
check "farmer cannot open payouts admin" "$(curl -s -b "$D/farmer" -o /dev/null -w '%{http_code}' "$B/admin/payouts.php")" "403"
for p in /admin/index.php /admin/payments.php /profile.php; do check "admin $p" "$(curl -s -b "$D/admin" -o /dev/null -w '%{http_code}' "$B$p")" "200"; done
check "buyer profile" "$(curl -s -b "$D/buyer" -o /dev/null -w '%{http_code}' "$B/profile.php")" "200"

echo "== 7. Paynow protocol (fake Paynow server on :8001)"
cat > "$APP/config/config.local.php" <<'CFG'
<?php
return ['payments' => ['provider' => 'paynow'], 'paynow' => [
  'integration_id' => '12345', 'integration_key' => 'test-integration-key', 'auth_email' => 'merchant@example.com',
  'initiate_url' => 'http://127.0.0.1:8001/interface/initiatetransaction',
  'mobile_url' => 'http://127.0.0.1:8001/interface/remotetransaction']];
CFG
login buyer buyer@agriplex.test
O=$(make_order 3 10 2 farmer)
LOC=$(post buyer "/order.php?id=$O" "action=pay&delivery_address=Harare&method=web" | cut -d' ' -f2)
check "web initiate accepted by fake Paynow (hash + field order ok); buyer sent to browserurl" "$LOC" "https://www.paynow.co.zw/Payment/ConfirmPayment/9999"
REF=$(SQL "SELECT provider_ref FROM payments WHERE order_id=$O ORDER BY id DESC LIMIT 1")
check "amount sent with 2 decimals" "$(grep -o 'amount=[0-9.]*' "$FAKE_PAYNOW_LOG")" "amount=20.40"
check "poll URL stored" "$(SQL "SELECT poll_url FROM payments WHERE provider_ref='$REF'")" "https://www.paynow.co.zw/Interface/CheckPayment/?guid=test-$REF"
mk() { $PHP -r '$f=["reference"=>$argv[1],"paynowreference"=>"778899","amount"=>$argv[2],"status"=>$argv[3],"pollurl"=>"https://www.paynow.co.zw/x"]; $s=implode("",$f); $f["hash"]=strtoupper(hash("sha512",$s."test-integration-key")); echo http_build_query($f);' "$1" "$2" "$3"; }
check "tampered status update rejected" "$(curl -s -o /dev/null -w '%{http_code}' -X POST --data "$(mk $REF 20.40 Paid | sed 's/amount=20.40/amount=0.01/')" $B/webhooks/payment.php)" "400"
curl -s -o /dev/null -X POST --data "$(mk $REF 20.40 Sent)" $B/webhooks/payment.php
check "'Sent' status keeps payment pending" "$(SQL "SELECT CONCAT(status,'/',last_status) FROM payments WHERE provider_ref='$REF'")" "created/sent"
curl -s -o /dev/null -X POST --data "$(mk $REF 20.40 Paid)" $B/webhooks/payment.php
check "'Paid' status update marks order paid" "$(SQL "SELECT CONCAT(o.status,'/',p.status,'/',p.provider_txn_ref) FROM orders o JOIN payments p ON p.order_id=o.id WHERE p.provider_ref='$REF'")" "paid/held/778899"
check "repeat 'Paid' update ignored" "$(curl -s -X POST --data "$(mk $REF 20.40 Paid)" $B/webhooks/payment.php | grep -o duplicate)" "duplicate"
post farmer "/order.php?id=$O" "action=dispatch" >/dev/null
post buyer "/order.php?id=$O" "action=confirm" >/dev/null
check "Paynow payout queued as pending for admin" "$(SQL "SELECT CONCAT(type,'/',amount,'/',status) FROM payouts WHERE order_id=$O")" "seller_payout/20.00/pending"
O=$(make_order 3 10 2 farmer)
LOC=$(post buyer "/order.php?id=$O" "action=pay&delivery_address=Harare&method=ecocash&phone=0770000004" | cut -d' ' -f2)
check "mobile initiate accepted; sent to status page" "$(echo $LOC | grep -o '/pay/status.php')" "/pay/status.php"
check "mobile request carries phone+method+merchant authemail" "$(grep -o 'authemail=[^&]*&status=Message&phone=0770000004&method=ecocash' "$FAKE_PAYNOW_LOG" | cut -d'&' -f1)" "authemail=merchant%40example.com"
REF=$(SQL "SELECT provider_ref FROM payments WHERE order_id=$O ORDER BY id DESC LIMIT 1")
curl -s -o /dev/null -X POST --data "$(mk $REF 20.40 Cancelled)" $B/webhooks/payment.php
check "'Cancelled' marks payment failed, order still payable" "$(SQL "SELECT CONCAT(o.status,'/',p.status) FROM orders o JOIN payments p ON p.order_id=o.id WHERE p.provider_ref='$REF'")" "agreed/failed"
SQL "UPDATE payments SET poll_url='http://evil.example/poll' WHERE provider_ref='$REF'"
check "status page does not call non-Paynow poll URLs" "$(curl -s -b "$D/buyer" -o /dev/null -w '%{http_code}' "$B/pay/status.php?ref=$REF")" "200"
rm -f "$APP/config/config.local.php"
finish
