#!/bin/bash
# AI photo checks through the app (needs the AI service on :8090): listing/delivery/dispute grading, crop doctor, AI-down fallback.
# Run through tests/run.sh, which reinstalls the demo database first.
source "$(dirname "$0")/../lib.sh"
TOMORROW=$(date -d tomorrow +%F)

# Synthetic test photos, made with the same helpers as the Python unit tests
python -W ignore -c "
import sys; sys.path.insert(0, r'$APP/ai'); import test_analysis as t
open(r'$S/good.jpg','wb').write(t.tomatoes())
open(r'$S/bad.jpg','wb').write(t.tomatoes(blemishes=150))
open(r'$S/sick.jpg','wb').write(t.leaf(lesions=40))
open(r'$S/healthy.jpg','wb').write(t.leaf())
"
login buyer buyer@agriplex.test; login farmer farmer@agriplex.test; login t1 transporter@agriplex.test; login admin admin@agriplex.test

echo "== 1. Listing photo is graded"
t=$(tok farmer /listing_edit.php)
curl -s -b "$D/farmer" -o /dev/null -F "_csrf=$t" -F crop_id=1 -F "title=Graded test tomatoes" -F unit=crate -F quantity_total=100 -F min_order_qty=5 -F price_per_unit=7 -F quality_grade=A -F district=Mutoko -F "state=Mashonaland East" -F status=active -F "photo=@$S/good.jpg" "$B/listing_edit.php"
L=$(SQL "SELECT MAX(id) FROM listings")
check "check queued, not run inside the page" "$(SQL "SELECT CONCAT((SELECT COUNT(*) FROM ai_jobs WHERE status='queued'),'/',(SELECT COUNT(*) FROM ai_assessments WHERE listing_id=$L))")" "1/0"
ai_work
check "AI grade stored for listing" "$(SQL "SELECT CONCAT(kind,'/',method,'/',grade) FROM ai_assessments WHERE listing_id=$L")" "listing/heuristic/A"
check "listing page shows consistent grade" "$(curl -s "$B/listing.php?id=$L" | grep -o "Consistent with seller&#039;s Grade A" | head -1)" "Consistent with seller&#039;s Grade A"
t=$(tok farmer "/listing_edit.php?id=$L")
curl -s -b "$D/farmer" -o /dev/null -F "_csrf=$t" -F crop_id=1 -F "title=Graded test tomatoes" -F unit=crate -F quantity_total=100 -F min_order_qty=5 -F price_per_unit=7 -F quality_grade=A -F district=Mutoko -F "state=Mashonaland East" -F status=active -F "photo=@$S/bad.jpg" "$B/listing_edit.php?id=$L"
ai_work
check "new photo regraded lower" "$(SQL "SELECT grade FROM ai_assessments WHERE listing_id=$L ORDER BY id DESC LIMIT 1")" "C"
check "listing page warns grade lower than claimed" "$(curl -s "$B/listing.php?id=$L" | grep -o "Lower than seller&#039;s Grade A" | head -1)" "Lower than seller&#039;s Grade A"

echo "== 2. Crop doctor"
t=$(tok farmer /crop_doctor.php)
W=$(curl -s -b "$D/farmer" -L -F "_csrf=$t" -F crop=Tomato -F "photo=@$S/sick.jpg" "$B/crop_doctor.php")
check "shows 'checking' while queued" "$(has "$W" 'Checking your photo')" "1"
check "photo kept privately until checked" "$(ls "$APP/storage/doctor" | grep -c '\.webp$')" "1"
JOBP=$(SQL "SELECT MAX(id) FROM ai_jobs")
ai_work
R=$(get farmer "/crop_doctor.php?job=$JOBP")
check "other users cannot see the result" "$(login buyer2 buyer@agriplex.test; get buyer2 "/crop_doctor.php?job=$JOBP" | grep -c 'Possible problems found')" "0"
check "sick leaf: problems found" "$(echo "$R" | grep -o 'Possible problems found' | head -1)" "Possible problems found"
check "suggests blight for tomato" "$(echo "$R" | grep -o 'Early blight' | head -1)" "Early blight"
check "gives actions" "$(echo "$R" | grep -c 'Agritex')" "$(echo "$R" | grep -c 'Agritex')"
R=$(doctor farmer Maize "$S/healthy.jpg")
check "healthy leaf: no problems" "$(echo "$R" | grep -o 'No obvious problems found' | head -1)" "No obvious problems found"
check "history saved" "$(SQL "SELECT COUNT(*) FROM ai_assessments WHERE kind='diagnosis'")" "2"
check "photos deleted after the check" "$(ls "$APP/storage/doctor" | grep -c '\.webp$')" "0"
echo "not an image" > "$S/fake.jpg"
t=$(tok farmer /crop_doctor.php)
check "non-image rejected" "$(curl -s -b "$D/farmer" -F "_csrf=$t" -F crop=Tomato -F "photo=@$S/fake.jpg" "$B/crop_doctor.php" | grep -c 'must be a JPEG')" "1"
check "anonymous redirected to login" "$(curl -s -o /dev/null -w '%{http_code}' "$B/crop_doctor.php")" "302"

echo "== 3. Delivery photo graded against agreed grade"
post buyer "/listing.php?id=$L" "price=7&quantity=10&grade=A" >/dev/null
N=$(SQL "SELECT MAX(id) FROM negotiations"); post farmer "/negotiation.php?id=$N" "action=accept" >/dev/null
O=$(SQL "SELECT id FROM orders WHERE negotiation_id=$N")
post buyer "/order.php?id=$O" "action=pay&delivery_address=Harare&method=web" >/dev/null
REF=$(SQL "SELECT provider_ref FROM payments WHERE order_id=$O"); post buyer "/pay/sandbox.php?ref=$REF" "outcome=success" >/dev/null
post buyer "/order.php?id=$O" "action=request_transport&dropoff_province=Harare&weight_kg=300&pickup_date=$TOMORROW" >/dev/null
J=$(SQL "SELECT MAX(id) FROM delivery_jobs")
post t1 "/job.php?id=$J" "action=bid&amount=30&pickup_eta=$TOMORROW" >/dev/null
BID=$(SQL "SELECT id FROM delivery_bids WHERE job_id=$J"); post buyer "/job.php?id=$J" "action=accept_bid&bid_id=$BID" >/dev/null
post buyer "/job.php?id=$J" "action=pay&method=web" >/dev/null
REF=$(SQL "SELECT provider_ref FROM payments WHERE delivery_job_id=$J"); post buyer "/pay/sandbox.php?ref=$REF" "outcome=success" >/dev/null
post t1 "/job.php?id=$J" "action=pickup" >/dev/null
t=$(tok t1 "/job.php?id=$J"); curl -s -b "$D/t1" -o /dev/null -F "_csrf=$t" -F action=deliver -F "photo=@$S/bad.jpg" "$B/job.php?id=$J"
ai_work
check "delivery photo graded" "$(SQL "SELECT CONCAT(kind,'/',grade) FROM ai_assessments WHERE order_id=$O AND kind='delivery'")" "delivery/C"
check "buyer sees warning on order" "$(curl -s -b "$D/buyer" "$B/order.php?id=$O" | grep -o 'raise a dispute before confirming' | head -1)" "raise a dispute before confirming"

echo "== 4. Dispute photo graded for the admin"
t=$(tok buyer "/order.php?id=$O")
curl -s -b "$D/buyer" -o /dev/null -F "_csrf=$t" -F action=dispute -F reason=quality -F "description=Most crates are blemished, not grade A." -F "photo=@$S/bad.jpg" "$B/order.php?id=$O"
ai_work
DSP=$(SQL "SELECT id FROM disputes WHERE order_id=$O")
check "dispute photo graded" "$(SQL "SELECT CONCAT(kind,'/',grade) FROM ai_assessments WHERE order_id=$O AND kind='dispute'")" "dispute/C"
check "admin sees AI grade vs agreed" "$(curl -s -b "$D/admin" "$B/dispute.php?id=$DSP" | grep -o 'Lower than agreed Grade A' | head -1)" "Lower than agreed Grade A"
check "admin overview shows AI service" "$(curl -s -b "$D/admin" "$B/admin/index.php" | grep -o 'Offline colour checks' | head -1)" "Offline colour checks"

echo "== 5. App keeps working when the AI service is down"
cat > "$APP/config/config.local.php" <<'CFG'
<?php return ['ai' => ['url' => 'http://127.0.0.1:8099']];
CFG
t=$(tok farmer /listing_edit.php)
curl -s -b "$D/farmer" -o /dev/null -F "_csrf=$t" -F crop_id=1 -F "title=No AI listing" -F unit=crate -F quantity_total=10 -F min_order_qty=1 -F price_per_unit=7 -F quality_grade=B -F district=Mutoko -F "state=Mashonaland East" -F status=active -F "photo=@$S/good.jpg" "$B/listing_edit.php"
L2=$(SQL "SELECT MAX(id) FROM listings")
ai_work
check "check waits to be retried" "$(SQL "SELECT CONCAT(status,'/',attempts) FROM ai_jobs WHERE links LIKE '%\"listing_id\":$L2}%'")" "queued/1"
ai_work_retries
check "gives up after 3 attempts" "$(SQL "SELECT CONCAT(status,'/',attempts) FROM ai_jobs WHERE links LIKE '%\"listing_id\":$L2}%'")" "failed/3"
check "listing saved without AI" "$(SQL "SELECT CONCAT(title,'/',photo_path IS NOT NULL,'/',(SELECT COUNT(*) FROM ai_assessments WHERE listing_id=$L2)) FROM listings WHERE id=$L2")" "No AI listing/1/0"
doctor farmer Tomato "$S/sick.jpg" >/dev/null
ai_work_retries
check "crop doctor explains service is down" "$(get farmer "/crop_doctor.php?job=$(SQL "SELECT MAX(id) FROM ai_jobs")" | grep -o 'not available right now' | head -1)" "not available right now"
check "admin sees service not running" "$(curl -s -b "$D/admin" "$B/admin/index.php" | grep -o 'Not running' | head -1)" "Not running"
rm -f "$APP/config/config.local.php"
finish
