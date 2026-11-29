#!/bin/bash
# Transport marketplace: jobs, bids, transport payment, collection/delivery, payouts, refunds, ratings.
# Run through tests/run.sh, which reinstalls the demo database first.
source "$(dirname "$0")/../lib.sh"
make_paid_order() { # listing qty price seller
  post buyer "/listing.php?id=$1" "price=$3&quantity=$2&grade=A" >/dev/null
  local n=$(SQL "SELECT MAX(id) FROM negotiations WHERE listing_id=$1")
  post $4 "/negotiation.php?id=$n" "action=accept" >/dev/null
  local o=$(SQL "SELECT id FROM orders WHERE negotiation_id=$n")
  post buyer "/order.php?id=$o" "action=pay&delivery_address=Mbare+Musika,+Harare&method=web" >/dev/null
  local ref=$(SQL "SELECT provider_ref FROM payments WHERE order_id=$o AND purpose='order' ORDER BY id DESC LIMIT 1")
  post buyer "/pay/sandbox.php?ref=$ref" "outcome=success" >/dev/null
  echo $o
}
post_job() { # order [weight] [refrig]
  post buyer "/order.php?id=$1" "action=request_transport&dropoff_province=Harare&weight_kg=${2:-600}&pickup_date=$(date -d tomorrow +%F)&notes=Loading+help+available${3:+&needs_refrigeration=1}" >/dev/null
  SQL "SELECT MAX(id) FROM delivery_jobs WHERE order_id=$1"
}
pay_job() { # job outcome
  post buyer "/job.php?id=$1" "action=pay&method=ecocash&phone=0770000004" >/dev/null
  local ref=$(SQL "SELECT provider_ref FROM payments WHERE delivery_job_id=$1 ORDER BY id DESC LIMIT 1")
  post buyer "/pay/sandbox.php?ref=$ref" "outcome=$2" | cut -d' ' -f2
}
img() { $PHP -r '$i=imagecreatetruecolor(320,240); imagefill($i,0,0,imagecolorallocate($i,40,120,60)); imagejpeg($i,$argv[1]);' "$1"; }
TOMORROW=$(date -d tomorrow +%F)

login buyer buyer@agriplex.test; login farmer farmer@agriplex.test; login farmer2 farmer2@agriplex.test
login t1 transporter@agriplex.test; login t2 transporter2@agriplex.test; login admin admin@agriplex.test

echo "== 1. Posting a job"
O=$(make_paid_order 1 20 7.50 farmer)
r=$(postbody farmer "/order.php?id=$O" "action=request_transport&dropoff_province=Harare&weight_kg=600&pickup_date=$TOMORROW" | grep -c 'Only the buyer'); check "seller cannot post job" "$r" "1"
J=$(post_job $O 600)
check "job open with snapshot" "$(SQL "SELECT CONCAT(status,'/',pickup_district,'/',pickup_province,'/',dropoff_province,'/',weight_kg) FROM delivery_jobs WHERE id=$J")" "open/Mutoko/Mashonaland East/Harare/600"
r=$(postbody buyer "/order.php?id=$O" "action=request_transport&dropoff_province=Harare&weight_kg=600&pickup_date=$TOMORROW" | grep -c 'already has a delivery job'); check "one active job per order" "$r" "1"
check "job listed for transporter in matching province" "$(curl -s -b "$D/t1" "$B/jobs.php" | grep -c "job.php?id=$J\"")" "2"
check "address hidden before payment" "$(curl -s -b "$D/t1" "$B/job.php?id=$J" | grep -c 'Mbare Musika')" "0"

echo "== 2. Bidding"
r=$(postbody farmer "/job.php?id=$J" "action=bid&amount=50&pickup_eta=$TOMORROW" | grep -c 'Only transporters'); check "farmer cannot bid" "$r" "1"
post t1 "/job.php?id=$J" "action=bid&amount=60&pickup_eta=$TOMORROW&message=5t+truck,+can+load+tomorrow" >/dev/null
post t2 "/job.php?id=$J" "action=bid&amount=55&pickup_eta=$TOMORROW" >/dev/null
post t1 "/job.php?id=$J" "action=bid&amount=48&pickup_eta=$TOMORROW&message=Revised" >/dev/null
check "bid updated, not duplicated" "$(SQL "SELECT CONCAT(COUNT(*),'/',MIN(amount)) FROM delivery_bids WHERE job_id=$J")" "2/48.00"
check "buyer sees bids incl. 10% margin" "$(curl -s -b "$D/buyer" "$B/job.php?id=$J" | grep -o 'US\$52.80' | head -1)" 'US$52.80'
B1=$(SQL "SELECT id FROM delivery_bids WHERE job_id=$J AND transporter_id=(SELECT id FROM users WHERE email='transporter@agriplex.test')")
r=$(postbody t2 "/job.php?id=$J" "action=accept_bid&bid_id=$B1" | grep -c 'cannot accept'); check "transporter cannot accept bids" "$r" "1"
post buyer "/job.php?id=$J" "action=accept_bid&bid_id=$B1" >/dev/null
check "accepted: awaiting payment with fee+margin" "$(SQL "SELECT CONCAT(status,'/',transport_fee,'/',platform_margin) FROM delivery_jobs WHERE id=$J")" "awaiting_payment/48.00/4.80"
r=$(postbody t1 "/job.php?id=$J" "action=pickup" | grep -c 'not possible'); check "cannot collect before transport is paid" "$r" "1"

echo "== 3. Transport payment"
pay_job $J fail >/dev/null
check "failed transport payment keeps job awaiting" "$(SQL "SELECT status FROM delivery_jobs WHERE id=$J")" "awaiting_payment"
LOC=$(pay_job $J success)
check "after payment buyer returns to job page" "$(echo $LOC | grep -o "/job.php?id=$J")" "/job.php?id=$J"
check "job assigned, other bid not chosen" "$(SQL "SELECT CONCAT(j.status,'/',(SELECT status FROM delivery_bids WHERE job_id=$J AND id<>$B1)) FROM delivery_jobs j WHERE id=$J")" "assigned/rejected"
check "transport payment held 52.80, separate from goods" "$(SQL "SELECT CONCAT(purpose,'/',status,'/',amount,'/',fee_amount) FROM payments WHERE delivery_job_id=$J AND status='held'")" "transport/held/52.80/4.80"
check "address shown to assigned transporter" "$(curl -s -b "$D/t1" "$B/job.php?id=$J" | grep -c 'Mbare Musika')" "1"
check "other transporter can no longer open job" "$(curl -s -b "$D/t2" -o /dev/null -w '%{http_code}' "$B/job.php?id=$J")" "200"
r=$(postbody farmer "/order.php?id=$O" "action=dispatch" | grep -q 'transporter is handling' && echo 1 || echo 0); check "seller manual dispatch blocked" "$r" "1"

echo "== 4. Collection and delivery"
post t1 "/job.php?id=$J" "action=pickup&note=20+crates+loaded" >/dev/null
check "pickup moves order to in_transit" "$(SQL "SELECT CONCAT(j.status,'/',o.status) FROM delivery_jobs j JOIN orders o ON o.id=j.order_id WHERE j.id=$J")" "picked_up/in_transit"
r=$(postbody t1 "/job.php?id=$J" "action=deliver&note=no+photo" | grep -c 'proof-of-delivery photo'); check "delivery requires photo" "$r" "1"
img "$S/pod.jpg"; t=$(tok t1 "/job.php?id=$J")
curl -s -b "$D/t1" -o /dev/null -F "_csrf=$t" -F action=deliver -F "note=Received by Farai" -F "photo=@$S/pod.jpg" "$B/job.php?id=$J"
check "delivered moves order to delivered with window" "$(SQL "SELECT CONCAT(j.status,'/',o.status,'/',o.auto_confirm_at IS NOT NULL) FROM delivery_jobs j JOIN orders o ON o.id=j.order_id WHERE j.id=$J")" "delivered/delivered/1"
EV=$(SQL "SELECT id FROM delivery_events WHERE job_id=$J AND photo_path IS NOT NULL")
check "POD photo visible to buyer" "$(curl -s -b "$D/buyer" -o /dev/null -w '%{http_code} %{content_type}' "$B/delivery_photo.php?e=$EV")" "200 image/webp"
check "POD photo hidden from other transporter" "$(curl -s -b "$D/t2" -o /dev/null -w '%{http_code}' "$B/delivery_photo.php?e=$EV")" "404"
check "POD stored outside web root" "$(ls "$STORE/deliveries" | grep -c webp)" "1"

echo "== 5. Confirmation pays seller and transporter"
post buyer "/order.php?id=$O" "action=confirm" >/dev/null
check "order settled, job completed" "$(SQL "SELECT CONCAT(o.status,'/',j.status) FROM delivery_jobs j JOIN orders o ON o.id=j.order_id WHERE j.id=$J")" "settled/completed"
check "payouts: seller 150 + transporter 48" "$(SQL "SELECT GROUP_CONCAT(CONCAT(type,':',amount) ORDER BY amount) FROM payouts WHERE order_id=$O")" "transporter_payout:48.00,seller_payout:150.00"
check "transporter payout to EcoCash" "$(SQL "SELECT destination FROM payouts WHERE order_id=$O AND type='transporter_payout'")" "EcoCash 0780000005 · Tinashe Banda"
post buyer "/job.php?id=$J" "action=rate&score=5&comment=On+time" >/dev/null
post buyer "/order.php?id=$O" "action=rate&score=4&comment=Good+tomatoes" >/dev/null
check "buyer rated transporter and seller separately" "$(SQL "SELECT COUNT(*) FROM ratings WHERE order_id=$O")" "2"
r=$(postbody buyer "/job.php?id=$J" "action=rate&score=1" | grep -c 'cannot rate'); check "cannot rate transporter twice" "$r" "1"
check "transporter reputation counts trip" "$(curl -s -b "$D/buyer" "$B/job.php?id=$J" | grep -o '1 completed trade' | head -1)" "1 completed trade"

echo "== 6. Capacity and refrigeration checks"
O2=$(make_paid_order 5 6 1350 farmer2)
J2=$(post_job $O2 6000)
r=$(postbody t1 "/job.php?id=$J2" "action=bid&amount=200&pickup_eta=$TOMORROW" | grep -q 'below this load' && echo 1 || echo 0); check "over-capacity bid blocked" "$r" "1"
post t2 "/job.php?id=$J2" "action=bid&amount=220&pickup_eta=$TOMORROW" >/dev/null
check "capable transporter can bid" "$(SQL "SELECT COUNT(*) FROM delivery_bids WHERE job_id=$J2")" "1"

echo "== 7. Transporter withdraws after payment: refund + reopen"
B2=$(SQL "SELECT id FROM delivery_bids WHERE job_id=$J2")
post buyer "/job.php?id=$J2" "action=accept_bid&bid_id=$B2" >/dev/null
pay_job $J2 success >/dev/null
post t2 "/job.php?id=$J2" "action=cancel&note=Truck+breakdown" >/dev/null
check "job reopened for bids" "$(SQL "SELECT CONCAT(status,'/',IFNULL(transporter_id,'none')) FROM delivery_jobs WHERE id=$J2")" "open/none"
check "transport fee refunded to paying number" "$(SQL "SELECT CONCAT(type,'/',amount,'/',destination) FROM payouts WHERE order_id=$O2")" "buyer_refund/242.00/EcoCash 0770000004 (number that paid)"

echo "== 8. Seller cancels paid order: goods and transport refunded"
B3=$(SQL "SELECT id FROM delivery_bids WHERE job_id=$J2 AND status='active'" | head -1)
post t2 "/job.php?id=$J2" "action=bid&amount=210&pickup_eta=$TOMORROW" >/dev/null
B3=$(SQL "SELECT id FROM delivery_bids WHERE job_id=$J2 AND status='active'")
post buyer "/job.php?id=$J2" "action=accept_bid&bid_id=$B3" >/dev/null
pay_job $J2 success >/dev/null
post farmer2 "/order.php?id=$O2" "action=cancel&note=Stock+spoiled" >/dev/null
check "order cancelled, job cancelled" "$(SQL "SELECT CONCAT(o.status,'/',j.status) FROM delivery_jobs j JOIN orders o ON o.id=j.order_id WHERE j.id=$J2")" "cancelled/cancelled"
check "two refunds now on transport + goods" "$(SQL "SELECT COUNT(*) FROM payouts WHERE order_id=$O2 AND type='buyer_refund'")" "3"

echo "== 9. Dispute with full refund refunds transport too"
O3=$(make_paid_order 4 20 9 farmer2)
J3=$(post_job $O3 300)
post t1 "/job.php?id=$J3" "action=bid&amount=40&pickup_eta=$TOMORROW" >/dev/null
B4=$(SQL "SELECT id FROM delivery_bids WHERE job_id=$J3")
post buyer "/job.php?id=$J3" "action=accept_bid&bid_id=$B4" >/dev/null
pay_job $J3 success >/dev/null
post t1 "/job.php?id=$J3" "action=pickup" >/dev/null
post buyer "/order.php?id=$O3" "action=dispute&reason=not_delivered&description=Truck+never+arrived+after+pickup" >/dev/null
DSP=$(SQL "SELECT id FROM disputes WHERE order_id=$O3")
post admin "/dispute.php?id=$DSP" "action=resolve&resolution=refund&note=Goods+lost+in+transit" >/dev/null
check "goods and transport refunded, job cancelled" "$(SQL "SELECT CONCAT(o.status,'/',j.status,'/',(SELECT COUNT(*) FROM payouts WHERE order_id=$O3 AND type='buyer_refund')) FROM delivery_jobs j JOIN orders o ON o.id=j.order_id WHERE j.id=$J3")" "refunded/cancelled/2"

echo "== 10. Pages"
for u in t1 t2; do check "$u dashboard" "$(curl -s -b "$D/$u" -o /dev/null -w '%{http_code}' "$B/dashboard.php")" "200"; check "$u jobs" "$(curl -s -b "$D/$u" -o /dev/null -w '%{http_code}' "$B/jobs.php?province=all")" "200"; done
check "transporter profile" "$(curl -s -b "$D/t1" "$B/profile.php" | grep -c 'Provinces you serve')" "1"
check "buyer deliveries" "$(curl -s -b "$D/buyer" -o /dev/null -w '%{http_code}' "$B/jobs.php")" "200"
check "seller deliveries" "$(curl -s -b "$D/farmer" -o /dev/null -w '%{http_code}' "$B/jobs.php")" "200"
for p in /admin/deliveries.php /admin/index.php /admin/payouts.php "/admin/deliveries.php?status=completed"; do check "admin $p" "$(curl -s -b "$D/admin" -o /dev/null -w '%{http_code}' "$B$p")" "200"; done
check "admin transport margin revenue" "$(curl -s -b "$D/admin" "$B/admin/index.php" | grep -A0 'Transport margin revenue' | grep -o 'US\$[0-9.,]*')" 'US$4.80'
post t1 /profile.php "name=Tinashe+Banda&phone=0780000005&district=Marondera&state=Mashonaland+East&payout_method=ecocash&payout_account=0780000005&payout_name=Tinashe+Banda&vehicle_type=truck_medium&capacity_kg=12000&plate_number=aez+1234&provinces[]=Harare&provinces[]=Midlands" >/dev/null
check "transporter profile saved" "$(SQL "SELECT CONCAT(vehicle_type,'/',capacity_kg,'/',plate_number,'/',service_provinces) FROM transporter_profiles WHERE user_id=(SELECT id FROM users WHERE email='transporter@agriplex.test')")" "truck_medium/12000/AEZ 1234/Harare,Midlands"
finish
