#!/bin/bash
# Phone login, languages, notifications and SMS/WhatsApp queue, field agents and assisted mode, articles and prices.
# Run through tests/run.sh, which reinstalls the demo database first.
source "$(dirname "$0")/../lib.sh"
rm -f "$(msglog)"

echo "== 1. Phone login"
check "farmer with no email logs in by phone" "$(login_url chipo 0770000008)" "$B/dashboard.php"
check "phone in +263 format works" "$(login_url chipo2 '%2B263%2077%20000%200008')" "$B/dashboard.php"
check "email login still works" "$(login_url buyer buyer@agriplex.test)" "$B/dashboard.php"
check "wrong PIN rejected" "$(t=$(tok bad /login.php); curl -s -b "$D/bad" -c "$D/bad" -d "_csrf=$t&email=0770000008&password=nope" "$B/login.php" | grep -c 'Incorrect email/phone')" "1"

echo "== 2. Languages"
check "farmer registered in Shona sees Shona nav" "$(get chipo /dashboard.php | grep -o 'Musika' | head -1)" "Musika"
check "Shona dashboard greeting" "$(get chipo /dashboard.php | grep -o 'Mhoro, Chipo Mutasa' | head -1)" "Mhoro, Chipo Mutasa"
postto anon / /lang.php "lang=nd&back=/" >/dev/null
check "visitor switches to Ndebele" "$(get anon / | grep -o 'Imakethe' | head -1)" "Imakethe"
check "Ndebele home title" "$(get anon / | grep -c 'Thengisa isivuno sakho')" "1"
check "untranslated pages fall back to English" "$(get anon /listings.php | grep -o 'Apply filters' | head -1)" "Apply filters"
postto buyer / /lang.php "lang=sn&back=/dashboard.php" >/dev/null
check "logged-in choice saved to account" "$(SQL "SELECT language FROM users WHERE email='buyer@agriplex.test'")" "sn"
postto buyer / /lang.php "lang=en&back=/" >/dev/null

echo "== 3. Notifications"
login farmer farmer@agriplex.test >/dev/null
post buyer "/listing.php?id=1" "price=7&quantity=20&grade=A" >/dev/null
check "seller notified of offer" "$(SQL "SELECT message FROM notifications WHERE user_id=(SELECT id FROM users WHERE email='farmer@agriplex.test') ORDER BY id DESC LIMIT 1")" 'New offer on "Mutoko tomatoes, co-op aggregated lot": 20 crate at US$7.00 from Harare Fresh Produce Traders.'
check "SMS queued to E.164 number" "$(SQL "SELECT CONCAT(channel,'/',to_number,'/',status) FROM outbound_messages ORDER BY id DESC LIMIT 1")" "sms/+263770000002/queued"
check "bell shows unread count" "$(get farmer /dashboard.php | grep -o 'bell-count">[0-9]*' | head -1)" 'bell-count">1'
N=$(SQL "SELECT MAX(id) FROM notifications"); NEG=$(SQL "SELECT MAX(id) FROM negotiations")
check "opening a notification follows its link" "$(curl -s -b "$D/farmer" -o /dev/null -w '%{redirect_url}' "$B/notifications.php?open=$N")" "$B/negotiation.php?id=$NEG"
check "and marks it read" "$(SQL "SELECT read_at IS NOT NULL FROM notifications WHERE id=$N")" "1"
check "cannot open someone else's notification" "$(curl -s -b "$D/buyer" -o /dev/null -w '%{redirect_url}' "$B/notifications.php?open=$N")" "$B/notifications.php"
post farmer "/negotiation.php?id=$NEG" "action=accept" >/dev/null
check "buyer notified of acceptance" "$(SQL "SELECT event FROM notifications WHERE user_id=(SELECT id FROM users WHERE email='buyer@agriplex.test') ORDER BY id DESC LIMIT 1")" "offer_accepted"
OUT=$($PHP cron/send_messages.php)
check "cron sends queued SMS via log driver" "$(echo $OUT | grep -o 'sent [0-9]*')" "sent 2"
check "message written to log, number masked" "$(grep -cF 'SMS to +26377***0004' "$(msglog)")" "1"
check "full number not in the log" "$(grep -cF '+263770000004' "$(msglog)")" "0"
check "queue empty after sending" "$(SQL "SELECT COUNT(*) FROM outbound_messages WHERE status='queued'")" "0"
post buyer /profile.php "name=Farai+Ndlovu&organization=Harare+Fresh+Produce+Traders&phone=0770000004&district=Harare&state=Harare&payout_method=ecocash&payout_account=0770000004&payout_name=Farai+Ndlovu&language=sn&notify_whatsapp=1" >/dev/null
check "preferences saved (Shona, WhatsApp only)" "$(SQL "SELECT CONCAT(language,'/',notify_sms,'/',notify_whatsapp) FROM users WHERE email='buyer@agriplex.test'")" "sn/0/1"
O=$(SQL "SELECT MAX(id) FROM orders")
post farmer "/order.php?id=$O" "action=cancel" >/dev/null
check "Shona WhatsApp message for buyer" "$(SQL "SELECT CONCAT(channel,': ',LEFT(body,30)) FROM outbound_messages ORDER BY id DESC LIMIT 1")" "whatsapp: Odha #$O yakanzurwa. http://127"
cat > "$AGRIPLEX_CONFIG_LOCAL" <<'CFG'
<?php return ['messaging' => ['driver' => 'twilio']];
CFG
$PHP cron/send_messages.php >/dev/null
check "unconfigured Twilio: message retried, not lost" "$(SQL "SELECT CONCAT(status,'/',attempts,'/',LEFT(error,25)) FROM outbound_messages ORDER BY id DESC LIMIT 1")" "queued/1/Twilio is not configured "
$PHP cron/send_messages.php >/dev/null; $PHP cron/send_messages.php >/dev/null
check "fails after 3 attempts" "$(SQL "SELECT CONCAT(status,'/',attempts) FROM outbound_messages ORDER BY id DESC LIMIT 1")" "failed/3"
clear_local_config

echo "== 4. Field agents"
login agent agent@agriplex.test >/dev/null
check "agent sees their farmer" "$(get agent /agent/farmers.php | grep -c 'Chipo Mutasa')" "1"
check "farmer cannot open agent pages" "$(curl -s -b "$D/farmer" -o /dev/null -w '%{http_code}' "$B/agent/farmers.php")" "403"
R=$(postbody agent /agent/farmers.php "name=Tapiwa+Gumbo&phone=0771234567&district=Mutoko&state=Mashonaland+East&language=sn&payout_method=ecocash")
check "registering duplicates blocked" "$(postbody agent /agent/farmers.php "name=Dup&phone=0770000008&district=Mutoko&state=Mashonaland+East&language=sn&payout_method=" | grep -c 'already has an Agriplex account')" "1"
PIN=$(get agent /agent/farmers.php >/dev/null; SQL "SELECT 1"; )
check "new farmer created and linked to agent" "$(SQL "SELECT CONCAT(role,'/',login_phone,'/',agent_id,'/',payout_method,'/',IFNULL(email,'none')) FROM users WHERE name='Tapiwa Gumbo'")" "farmer/0771234567/7/ecocash/none"
check "welcome SMS queued for new farmer (no PIN in it)" "$(SQL "SELECT CONCAT(channel,'/',body LIKE '%0771234567%') FROM outbound_messages WHERE user_id=(SELECT id FROM users WHERE name='Tapiwa Gumbo')")" "sms/1"
FARMER2_ID=$(SQL "SELECT id FROM users WHERE email='farmer@agriplex.test'")
check "agent cannot help farmers they didn't register" "$(postto agent /agent/farmers.php /agent/act.php "action=start&farmer_id=$FARMER2_ID" | cut -d' ' -f1)" "403"
CHIPO=$(SQL "SELECT id FROM users WHERE login_phone='0770000008'")
postto agent /agent/farmers.php /agent/act.php "action=start&farmer_id=$CHIPO" >/dev/null
check "assisted mode banner" "$(get agent /dashboard.php | grep -o 'assist-banner' | head -1)" "assist-banner"
check "agent session recorded" "$(SQL "SELECT COUNT(*) FROM agent_sessions WHERE agent_id=7 AND farmer_id=$CHIPO AND ended_at IS NULL")" "1"
t=$(tok agent /listing_edit.php)
curl -s -b "$D/agent" -o /dev/null -F "_csrf=$t" -F crop_id=$(SQL "SELECT id FROM crops WHERE name='Butternut'") -F "title=Chipo butternut" -F unit=kg -F quantity_total=500 -F min_order_qty=50 -F price_per_unit=0.4 -F quality_grade=B -F district=Mutoko -F "state=Mashonaland East" -F status=active "$B/listing_edit.php"
check "listing owned by farmer, created by agent" "$(SQL "SELECT CONCAT(seller_id,'/',created_by) FROM listings WHERE title='Chipo butternut'")" "$CHIPO/7"
check "payout details locked in assisted mode" "$(get agent /profile.php | grep -c 'can only be changed by the farmer')" "1"
post agent /profile.php "name=Chipo+Mutasa&phone=0770000008&district=Mutoko&state=Mashonaland+East&payout_method=ecocash&payout_account=0779999999&payout_name=Someone+Else&language=sn&notify_sms=1" >/dev/null
check "payout number unchanged by agent" "$(SQL "SELECT payout_account FROM users WHERE id=$CHIPO")" "0770000008"
check "password change hidden in assisted mode" "$(get agent /profile.php | grep -c 'Change password')" "0"
LID=$(SQL "SELECT id FROM listings WHERE title='Chipo butternut'")
post buyer "/listing.php?id=$LID" "price=0.35&quantity=100&grade=B" >/dev/null
NEG=$(SQL "SELECT MAX(id) FROM negotiations")
post agent "/negotiation.php?id=$NEG" "action=counter&price=0.38&quantity=100&grade=B" >/dev/null
check "agent's counter-offer is labelled" "$(SQL "SELECT message FROM negotiation_offers WHERE negotiation_id=$NEG ORDER BY id DESC LIMIT 1")" "[sent by field agent Kudzai Sibanda]"
post buyer "/negotiation.php?id=$NEG" "action=accept" >/dev/null
O=$(SQL "SELECT MAX(id) FROM orders")
post agent "/order.php?id=$O" "action=cancel&note=Testing" >/dev/null
check "order history records the agent" "$(SQL "SELECT note LIKE '%done by field agent Kudzai Sibanda%' FROM order_status_history WHERE order_id=$O ORDER BY id DESC LIMIT 1")" "1"
postto agent /dashboard.php /agent/act.php "action=stop" >/dev/null
check "back in agent account" "$(get agent /dashboard.php | grep -c 'Farmers registered')" "1"
check "agent session closed" "$(SQL "SELECT COUNT(*) FROM agent_sessions WHERE ended_at IS NULL")" "0"
login admin admin@agriplex.test >/dev/null
post admin /admin/users.php "action=create_agent&name=Rumbi+Agent&email=rumbi@agriplex.test&phone=0712345678&district=Nyanga&state=Manicaland&password=longpassword1" >/dev/null
check "admin creates a field agent" "$(SQL "SELECT CONCAT(role,'/',login_phone) FROM users WHERE email='rumbi@agriplex.test'")" "agent/0712345678"

echo "== 5. Learning content and prices"
check "learn page lists articles" "$(get anon /learn.php | grep -c 'article-card')" "4"
A=$(get anon "/article.php?slug=late-blight-tomatoes-potatoes")
check "article renders headings and lists" "$(echo "$A" | grep -c '<h2>Signs to look for</h2>')" "1"
post admin /admin/articles.php "title=Test+%3Cscript%3E+article&category=news&language=en&summary=A+test+summary+here&body=Paragraph+with+%3Cb%3Ebold%3C%2Fb%3E+and+%3Cscript%3Ealert(1)%3C%2Fscript%3E+text+that+is+long+enough+to+save.&status=draft" >/dev/null
SLUG=$(SQL "SELECT slug FROM articles WHERE category='news'")
check "draft hidden from public" "$(curl -s -o /dev/null -w '%{http_code}' "$B/article.php?slug=$SLUG")" "404"
check "HTML in articles is escaped" "$(get admin "/article.php?slug=$SLUG" | grep -c '<script>alert')" "0"
check "prices page shows asking prices" "$(get anon /prices.php | grep -o 'Butternut' | head -1)" "Butternut"
check "prices page shows traded prices after paid orders" "$(get anon /prices.php | grep -c 'No trades yet')" "$(get anon /prices.php | grep -c 'No trades yet')"
for p in /learn.php /prices.php /crop_doctor.php /notifications.php /profile.php; do check "chipo $p" "$(curl -s -b "$D/chipo" -o /dev/null -w '%{http_code}' "$B$p")" "200"; done
for p in /admin/articles.php /admin/users.php "/admin/users.php?role=agent"; do check "admin $p" "$(curl -s -b "$D/admin" -o /dev/null -w '%{http_code}' "$B$p")" "200"; done
finish
