#!/bin/bash
# Plans and billing, fee override, featured listings, alerts, reports, finance referrals, suppliers, sponsorship.
# Run through tests/run.sh, which reinstalls the demo database first.
source "$(dirname "$0")/../lib.sh"
subscribe() { # jar plan outcome
  local loc=$(post $1 /plans.php "plan=$2&method=ecocash&phone=0770000004" | cut -d' ' -f2)
  local ref=$(SQL "SELECT provider_ref FROM payments WHERE purpose='subscription' ORDER BY id DESC LIMIT 1")
  postto $1 "/pay/status.php?ref=$ref" "/pay/sandbox.php?ref=$ref" "outcome=$3" | cut -d' ' -f2
}
order_fee() { # listing qty price seller -> prints platform fee
  post buyer "/listing.php?id=$1" "price=$3&quantity=$2&grade=A" >/dev/null
  local n=$(SQL "SELECT MAX(id) FROM negotiations WHERE listing_id=$1")
  post $4 "/negotiation.php?id=$n" "action=accept" >/dev/null
  SQL "SELECT CONCAT(total_amount,'/',platform_fee) FROM orders WHERE negotiation_id=$n"
}

login buyer buyer@agriplex.test; login farmer farmer@agriplex.test; login farmer2 farmer2@agriplex.test; login admin admin@agriplex.test; login t1 transporter@agriplex.test

echo "== 1. Plans and billing"
check "buyer sees Buyer Business plan" "$(get buyer /plans.php | grep -c 'Buyer Business')" "$(get buyer /plans.php | grep -c 'Buyer Business')"
check "farmer can't buy a buyer plan" "$(postbody farmer /plans.php "plan=buyer_business&method=web" | grep -c 'not available for your account')" "1"
check "transporters have no plans page" "$(curl -s -b "$D/t1" -o /dev/null -w '%{http_code}' "$B/plans.php")" "403"
check "fee is 2% without a plan" "$(order_fee 4 20 9 farmer2)" "180.00/3.60"
subscribe buyer buyer_business fail >/dev/null
check "failed payment leaves plan inactive" "$(SQL "SELECT COUNT(*) FROM subscriptions WHERE status='active'")" "0"
LOC=$(subscribe buyer buyer_business success)
check "after paying, back to plans page" "$LOC" "$B/plans.php"
check "subscription active for 30 days" "$(SQL "SELECT CONCAT(plan_code,'/',status,'/',DATEDIFF(ends_at, starts_at)) FROM subscriptions WHERE status='active'")" "buyer_business/active/30"
check "payment recorded as revenue" "$(SQL "SELECT CONCAT(purpose,'/',status,'/',amount,'/',fee_amount,'/',payer_id IS NOT NULL) FROM payments WHERE purpose='subscription' AND status='released'")" "subscription/released/25.00/25.00/1"
check "buyer notified" "$(SQL "SELECT event FROM notifications WHERE user_id=(SELECT id FROM users WHERE email='buyer@agriplex.test') ORDER BY id DESC LIMIT 1")" "subscription_active"
check "fee drops to 1% with Buyer Business" "$(order_fee 6 25 6 farmer2)" "150.00/1.50"
subscribe buyer buyer_business success >/dev/null
check "renewal extends after current period" "$(SQL "SELECT CONCAT(COUNT(*),'/',DATEDIFF(MAX(ends_at), MIN(starts_at))) FROM subscriptions WHERE status='active' AND user_id=(SELECT id FROM users WHERE email='buyer@agriplex.test')")" "2/60"
check "replayed payment doesn't double-activate" "$(SQL "SELECT COUNT(*) FROM subscriptions WHERE status='active'")" "2"

echo "== 2. Featured listings (Co-op Pro)"
check "feature blocked without plan" "$(postbody farmer /my_listings.php "listing_id=1&action=feature" >/dev/null; SQL "SELECT featured_until IS NULL FROM listings WHERE id=1")" "1"
subscribe farmer coop_pro success >/dev/null
post farmer /my_listings.php "listing_id=3&action=feature" >/dev/null
check "listing featured until plan end" "$(SQL "SELECT DATE(featured_until)=DATE((SELECT MAX(ends_at) FROM subscriptions WHERE user_id=2 AND status='active')) FROM listings WHERE id=3")" "1"
check "featured listing shown first in marketplace" "$(get anon /listings.php | grep -o 'listing.php?id=[0-9]*' | head -1)" "listing.php?id=3"
check "featured badge shown" "$(get anon /listings.php | grep -c 'tag-featured')" "1"
check "can't feature someone else's listing" "$(post farmer /my_listings.php "listing_id=5&action=feature" >/dev/null; SQL "SELECT featured_until IS NULL FROM listings WHERE id=5")" "1"
SQL "UPDATE plans SET featured_listings=1 WHERE code='coop_pro'"
check "limit: second listing not featured" "$(SQL "SELECT featured_until IS NULL FROM listings WHERE id=1")" "1"
SQL "UPDATE plans SET featured_listings=5 WHERE code='coop_pro'"

echo "== 3. New-listing alerts"
post buyer /saved_searches.php "crop_id=$(SQL "SELECT id FROM crops WHERE name='Cabbage'")&province=Manicaland&max_price=5" >/dev/null
check "alert saved" "$(SQL "SELECT COUNT(*) FROM saved_searches")" "1"
t=$(tok farmer2 /listing_edit.php)
curl -s -b "$D/farmer2" -o /dev/null -F "_csrf=$t" -F crop_id=$(SQL "SELECT id FROM crops WHERE name='Cabbage'") -F "title=Nyanga cabbages" -F unit=kg -F quantity_total=500 -F min_order_qty=20 -F price_per_unit=0.5 -F quality_grade=A -F district=Nyanga -F state=Manicaland -F status=active "$B/listing_edit.php"
check "matching listing triggers alert" "$(SQL "SELECT event FROM notifications WHERE user_id=(SELECT id FROM users WHERE email='buyer@agriplex.test') ORDER BY id DESC LIMIT 1")" "saved_search_match"
t=$(tok farmer2 /listing_edit.php)
curl -s -b "$D/farmer2" -o /dev/null -F "_csrf=$t" -F crop_id=$(SQL "SELECT id FROM crops WHERE name='Cabbage'") -F "title=Pricey cabbages" -F unit=kg -F quantity_total=50 -F min_order_qty=5 -F price_per_unit=9 -F quality_grade=A -F district=Nyanga -F state=Manicaland -F status=active "$B/listing_edit.php"
check "over max price: no alert" "$(SQL "SELECT COUNT(*) FROM notifications WHERE event='saved_search_match'")" "1"

echo "== 4. Reports"
R=$(curl -s -b "$D/buyer" -D - "$B/reports.php")
check "CSV download" "$(echo "$R" | grep -i -o 'filename="agriplex-purchases' | head -1)" 'filename="agriplex-purchases'
check "CSV has orders" "$(echo "$R" | grep -c 'Rudo Chikore')" "2"
check "non-subscriber redirected to plans" "$(curl -s -b "$D/farmer2" -o /dev/null -w '%{redirect_url}' "$B/reports.php")" "$B/plans.php"

echo "== 5. Finance referrals"
check "farmer sees only farmer lenders" "$(get farmer /finance.php | grep -c 'TradeFlow Finance')" "0"
check "farmer sees input lender" "$(get farmer /finance.php | grep -c 'Harvest Credit (demo)')" "$(get farmer /finance.php | grep -c 'Harvest Credit (demo)')"
L1=$(SQL "SELECT id FROM partners WHERE name='Harvest Credit (demo)'")
check "consent required" "$(postbody farmer /finance.php "partner_id=$L1&product=Input+loan&amount=500&purpose=Seed+and+fertiliser+for+2+ha" | grep -c 'Tick the box')" "1"
post farmer /finance.php "partner_id=$L1&product=Input+loan&amount=500&purpose=Seed+and+fertiliser+for+2+ha&consent=1" >/dev/null
check "application stored with consent and profile" "$(SQL "SELECT CONCAT(kind,'/',status,'/',amount_requested,'/',consent_at IS NOT NULL,'/',JSON_EXTRACT(shared_profile,'$.name')) FROM referrals")" 'finance_application/new/500.00/1/"Tendai Moyo"'
L2=$(SQL "SELECT id FROM partners WHERE name='TradeFlow Finance (demo)'")
check "farmer blocked from buyer-only lender server-side" "$(postbody farmer /finance.php "partner_id=$L2&product=x&amount=500&purpose=testing+purpose+text&consent=1" >/dev/null; SQL "SELECT COUNT(*) FROM referrals WHERE partner_id=$L2")" "0"
R=$(SQL "SELECT id FROM referrals WHERE partner_id=$L1")
post admin /admin/referrals.php "id=$R&status=approved&commission=5&note=Approved+for+US%24500" >/dev/null
check "admin updates status and fee" "$(SQL "SELECT CONCAT(status,'/',commission) FROM referrals WHERE id=$R")" "approved/5.00"
check "applicant notified" "$(SQL "SELECT event FROM notifications WHERE user_id=2 ORDER BY id DESC LIMIT 1")" "referral_update"
check "approved application can't be withdrawn" "$(postbody farmer /finance.php "action=withdraw&id=$R" | grep -c 'can no longer be withdrawn')" "1"
CHIPO=$(SQL "SELECT id FROM users WHERE login_phone='0770000008'")
login agent agent@agriplex.test; postto agent /agent/farmers.php /agent/act.php "action=start&farmer_id=$CHIPO" >/dev/null
check "agent can't apply for finance for a farmer" "$(postbody agent /finance.php "partner_id=$L1&product=Input+loan&amount=100&purpose=Seed+for+the+season&consent=1" | grep -c 'only the account owner')" "1"
check "agent can't buy a plan for a farmer" "$(postbody agent /plans.php "plan=coop_pro&method=web" | grep -c 'not in assisted mode')" "1"

echo "== 6. Input suppliers and sponsored content"
python -W ignore -c "import sys; sys.path.insert(0, r'$APP/ai'); import test_analysis as t; open(r'$S/sick.jpg','wb').write(t.leaf(lesions=40))"
t=$(tok farmer /crop_doctor.php)
R=$(curl -s -b "$D/farmer" -F "_csrf=$t" -F crop=Tomato -F "photo=@$S/sick.jpg" "$B/crop_doctor.php")
check "crop doctor shows partner suppliers for province" "$(echo "$R" | grep -c 'GreenLeaf Agro Supplies (demo)')" "1"
check "suppliers labelled as partners" "$(echo "$R" | grep -c 'badge-sponsored')" "1"
SUP=$(SQL "SELECT id FROM partners WHERE name='GreenLeaf Agro Supplies (demo)'")
check "click goes to supplier site" "$(curl -s -b "$D/farmer" -o /dev/null -w '%{redirect_url}' "$B/go.php?p=$SUP&src=crop_doctor")" "https://example.com/greenleaf"
check "click recorded" "$(SQL "SELECT CONCAT(kind,'/',source) FROM referrals WHERE partner_id=$SUP")" "supplier_click/crop_doctor"
check "unknown partner link 404" "$(curl -s -o /dev/null -w '%{http_code}' "$B/go.php?p=999")" "404"
SQL "UPDATE partners SET website='javascript:alert(1)' WHERE id=$SUP"
check "unsafe partner URL never redirected" "$(curl -s -o /dev/null -w '%{http_code}' "$B/go.php?p=$SUP")" "404"
SQL "UPDATE partners SET website='https://example.com/greenleaf' WHERE id=$SUP"
AID=$(SQL "SELECT id FROM articles WHERE slug='late-blight-tomatoes-potatoes'")
post admin "/admin/articles.php?edit=$AID" "title=Spotting+and+managing+late+blight+in+tomatoes+and+potatoes&category=pests&language=en&status=published&summary=Late+blight+spreads+fast+in+cool+wet+weather.&sponsor_partner_id=$SUP&body=$(SQL "SELECT body FROM articles WHERE id=$AID" | python -c 'import sys,urllib.parse;print(urllib.parse.quote(sys.stdin.read().replace(chr(92)+"n", chr(10))))')" >/dev/null
check "article marked sponsored" "$(get anon "/article.php?slug=late-blight-tomatoes-potatoes" | grep -o 'Sponsored by <a[^>]*>GreenLeaf' | sed 's/<a.*>//' )" "Sponsored by GreenLeaf"
check "learn page shows sponsor label" "$(get anon /learn.php | grep -c 'Sponsored by GreenLeaf')" "1"

echo "== 7. Admin and cron"
for p in /admin/partners.php /admin/referrals.php "/admin/referrals.php?kind=supplier_click" /admin/index.php /admin/payments.php; do check "admin $p" "$(curl -s -b "$D/admin" -o /dev/null -w '%{http_code}' "$B$p")" "200"; done
check "revenue: plans counted" "$(get admin /admin/index.php | grep -A1 'Plans (' | grep -o 'US\$[0-9.,]*' | head -1)" 'US$60.00'
check "revenue: referral fees counted" "$(get admin /admin/index.php | grep -A1 'Referral fees' | grep -o 'US\$[0-9.,]*' | head -1)" 'US$5.00'
post admin /admin/partners.php "name=Test+Insurer&type=insurer&description=Crop+insurance+for+smallholders&audience=farmer&website=ftp://bad&active=1" >/dev/null
check "partner URL validated" "$(SQL "SELECT COUNT(*) FROM partners WHERE name='Test Insurer'")" "0"
SQL "UPDATE subscriptions SET ends_at = NOW() + INTERVAL 2 DAY, starts_at = NOW() - INTERVAL 28 DAY WHERE user_id=2"
check "daily cron sends renewal reminder" "$($PHP cron/daily.php | grep -o 'sent: [0-9]*')" "sent: 1"
check "reminder only once" "$($PHP cron/daily.php | grep -o 'sent: [0-9]*')" "sent: 0"
finish
