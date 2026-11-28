#!/bin/bash
# Admin two-factor login (authenticator codes, recovery codes, setup, reset)
# and two-admin payout approval.
# Run through tests/run.sh, which reinstalls the demo database first.
source "$(dirname "$0")/../lib.sh"

# Password step only: prints where it redirected.
password_step() { local t; t=$(tok "$1" /login.php); curl -s -b "$D/$1" -c "$D/$1" -o /dev/null -w '%{redirect_url}' -d "_csrf=$t&email=$2&password=Agriplex%40123" "$B/login.php"; }
# Code step: prints the response body.
code_step() { local t; t=$(tok "$1" /login_2fa.php); printf '%s' "_csrf=$t&code=$2" | curl -s -b "$D/$1" -c "$D/$1" -d @- "$B/login_2fa.php"; }
code_for_secret() { "$PHP" -r 'require "includes/mfa.php"; echo totp_code($argv[1]);' "$1"; }

echo "== 1. Admin login needs the authenticator code"
check "password alone leads to the code step" "$(has "$(password_step a1 admin@agriplex.test)" '/login_2fa.php')" "1"
check "not logged in yet" "$(curl -s -b "$D/a1" -o /dev/null -w '%{redirect_url}' "$B/admin/index.php" | grep -c '/login.php')" "1"
check "wrong code refused" "$(code_step a1 000000 | grep -c 'That code is not correct')" "1"
CODE=$(totp admin@agriplex.test)
code_step a1 "$CODE" >/dev/null
check "right code logs in" "$(curl -s -b "$D/a1" -o /dev/null -w '%{http_code}' "$B/admin/index.php")" "200"
password_step a2 admin@agriplex.test >/dev/null
check "same code cannot be used twice" "$(code_step a2 "$CODE" | grep -c 'already used')" "1"
check "non-admins log in without a code" "$(login_url buyer buyer@agriplex.test | grep -c dashboard)" "1"
rm -f "$D/a2"; password_step a2 admin2@agriplex.test >/dev/null
for i in 1 2 3 4 5; do code_step a2 111111 >/dev/null; done
check "wrong codes are rate limited" "$(code_step a2 "$(totp admin2@agriplex.test)" | grep -c 'Too many wrong codes')" "1"
SQL "DELETE FROM login_attempts WHERE identifier LIKE 'mfa:%'"

echo "== 2. Recovery codes"
post a1 /admin/2fa.php "action=new_codes&code=$(totp admin@agriplex.test)" >/dev/null
PAGE=$(get a1 /admin/2fa.php)
RC=$(grep -o '<code>[0-9a-f]\{6\}-[0-9a-f]\{6\}</code>' <<< "$PAGE" | head -1 | sed 's/<[^>]*>//g')
check "8 recovery codes shown once" "$(grep -o '<code>[0-9a-f]\{6\}-[0-9a-f]\{6\}</code>' <<< "$PAGE" | wc -l | tr -d ' ')" "8"
check "only hashes stored" "$(SQL "SELECT COUNT(*) FROM recovery_codes r JOIN users u ON u.id=r.user_id WHERE u.email='admin@agriplex.test' AND r.code_hash LIKE '\$2y\$%'")" "8"
check "not shown again" "$(get a1 /admin/2fa.php | grep -c "${RC:-no-code-found}")" "0"
password_step r1 admin@agriplex.test >/dev/null
code_step r1 "$RC" >/dev/null
check "recovery code logs in" "$(curl -s -b "$D/r1" -o /dev/null -w '%{http_code}' "$B/admin/index.php")" "200"
password_step r2 admin@agriplex.test >/dev/null
check "recovery code works only once" "$(code_step r2 "$RC" | grep -c 'not correct')" "1"
check "7 left" "$(get a1 /admin/2fa.php | grep -o 'Recovery codes left: <strong>[0-9]*' | grep -o '[0-9]*$')" "7"

echo "== 3. New admins must set up two-factor login"
post a1 /admin/users.php "action=create_agent&new_role=admin&name=Third+Admin&email=admin3%40agriplex.test&phone=0712223334&district=Harare&state=Harare&password=Agriplex%40123" >/dev/null
check "admin created by an admin, logged" "$(SQL "SELECT CONCAT(u.role,'/',IFNULL(u.totp_enabled_at,'none'),'/',(SELECT COUNT(*) FROM admin_actions WHERE action='admin.create' AND target_id=u.id)) FROM users u WHERE email='admin3@agriplex.test'")" "admin/none/1"
check "first login: password only" "$(login_url n1 admin3@agriplex.test | grep -c dashboard)" "1"
for p in /admin/payouts.php /dashboard.php; do
  check "$p sends them to setup" "$(curl -s -b "$D/n1" -o /dev/null -w '%{redirect_url}' "$B$p" | grep -c '/admin/2fa.php')" "1"
done
SETUP=$(get n1 /admin/2fa.php)
KEY=$(grep -o '<code class="setup-key">[A-Z2-7 ]*</code>' <<< "$SETUP" | sed 's/<[^>]*>//g;s/ //g')
check "setup shows a 32-character key" "$(echo -n "$KEY" | wc -c | tr -d ' ')" "32"
check "and an authenticator link" "$(has "$SETUP" 'otpauth://totp/Agriplex')" "1"
r=$(postbody n1 /admin/2fa.php "action=enable&code=000000" | grep -c 'does not match'); check "wrong setup code refused" "$r" "1"
post n1 /admin/2fa.php "action=enable&code=$(code_for_secret "$KEY")" >/dev/null
PAGE=$(get n1 /admin/2fa.php)
check "turned on, recovery codes shown" "$(grep -c 'Save your recovery codes now' <<< "$PAGE")" "1"
check "admin pages open after setup" "$(curl -s -b "$D/n1" -o /dev/null -w '%{http_code}' "$B/admin/payouts.php")" "200"
check "next login asks for the code" "$(has "$(password_step n2 admin3@agriplex.test)" '/login_2fa.php')" "1"

echo "== 4. Secrets encrypted at rest with AGRIPLEX_APP_KEY"
ENC=$(AGRIPLEX_APP_KEY=test-key-0123456789abcdef0123456789 "$PHP" -r 'require "includes/bootstrap.php"; $e = secret_encrypt("JBSWY3DPEHPK3PXP"); echo substr($e,0,3), "|", strpos($e, "JBSWY3DP") === false ? "hidden" : "visible", "|", secret_decrypt($e);')
check "encrypted, unreadable, round-trips" "$ENC" "v1:|hidden|JBSWY3DPEHPK3PXP"
check "production requires the key" "$(has "$(AGRIPLEX_ENV=production "$PHP" "$APP/cron/daily.php" 2>&1)" 'AGRIPLEX_APP_KEY is missing')" "1"

echo "== 5. Resetting another admin's two-factor login"
A3=$(SQL "SELECT id FROM users WHERE email='admin3@agriplex.test'")
post a1 /admin/users.php "action=reset_mfa&user_id=$A3" >/dev/null
check "reset by another admin, logged" "$(SQL "SELECT CONCAT(IFNULL(totp_enabled_at,'none'),'/',(SELECT COUNT(*) FROM admin_actions WHERE action='mfa.reset' AND target_id=$A3)) FROM users WHERE id=$A3")" "none/1"
check "they must set it up again" "$(curl -s -b "$D/n1" -o /dev/null -w '%{redirect_url}' "$B/admin/index.php" | grep -c '/admin/2fa.php')" "1"
A1=$(SQL "SELECT id FROM users WHERE email='admin@agriplex.test'")
post a1 /admin/users.php "action=reset_mfa&user_id=$A1" >/dev/null
check "cannot reset your own" "$(SQL "SELECT totp_enabled_at IS NOT NULL FROM users WHERE id=$A1")" "1"

echo "== 6. Two-admin payout approval"
login b2 admin2@agriplex.test
SQL "INSERT INTO payouts (payment_id, order_id, recipient_id, type, amount, method, destination, status) SELECT 1, 1, 2, 'seller_payout', 25.00, 'ecocash', 'EcoCash 0770000002', 'pending' FROM DUAL WHERE EXISTS (SELECT 1 FROM payments WHERE id=1)" 2>/dev/null
if [ -z "$(SQL "SELECT id FROM payouts LIMIT 1")" ]; then
  # No payment yet in this suite: make one through the normal flow.
  login buyer buyer@agriplex.test; login farmer farmer@agriplex.test
  post buyer "/listing.php?id=1" "price=7.50&quantity=10&grade=A" >/dev/null
  N=$(SQL "SELECT MAX(id) FROM negotiations"); post farmer "/negotiation.php?id=$N" "action=accept" >/dev/null
  O=$(SQL "SELECT id FROM orders WHERE negotiation_id=$N")
  post buyer "/order.php?id=$O" "action=pay&delivery_address=Harare&method=web" >/dev/null
  REF=$(SQL "SELECT provider_ref FROM payments WHERE order_id=$O"); post buyer "/pay/sandbox.php?ref=$REF" "outcome=success" >/dev/null
  SQL "INSERT INTO payouts (payment_id, order_id, recipient_id, type, amount, method, destination, status) SELECT id, order_id, 2, 'seller_payout', 25.00, 'ecocash', 'EcoCash 0770000002', 'pending' FROM payments WHERE order_id=$O"
fi
PO=$(SQL "SELECT MAX(id) FROM payouts")
check "payouts page shows step 1" "$(get a1 /admin/payouts.php | grep -c 'Step 1 of 2')" "1"
post a1 /admin/payouts.php "payout_id=$PO&action=approve" >/dev/null
check "approval logged" "$(SQL "SELECT COUNT(*) FROM admin_actions WHERE action='payout.approve' AND target_id=$PO")" "1"
check "approver sees they cannot send" "$(get a1 /admin/payouts.php | grep -c 'A different admin must send it')" "1"
check "other admin sees step 2" "$(get b2 /admin/payouts.php | grep -c 'Step 2 of 2 · approved by Platform Admin')" "1"
post b2 /admin/payouts.php "payout_id=$PO&action=paid&reference=MP261128.0002.C00001" >/dev/null
check "sent by the second admin" "$(SQL "SELECT CONCAT(status,'/',(SELECT name FROM users WHERE id=approved_by),'/',(SELECT name FROM users WHERE id=completed_by)) FROM payouts WHERE id=$PO")" "paid/Platform Admin/Ops Admin"
SQL "UPDATE users SET status='suspended' WHERE email IN ('admin2@agriplex.test','admin3@agriplex.test')"
check "warning when only one admin is active" "$(get a1 /admin/payouts.php | grep -c 'Only one active admin')" "1"
SQL "UPDATE users SET status='active' WHERE email IN ('admin2@agriplex.test','admin3@agriplex.test')"
local_config "<?php return ['payouts' => ['two_admin_approval' => false]];"
SQL "INSERT INTO payouts (payment_id, order_id, recipient_id, type, amount, method, destination, status) SELECT payment_id, order_id, recipient_id, 'seller_payout', 5.00, 'ecocash', destination, 'pending' FROM payouts WHERE id=$PO"
PO2=$(SQL "SELECT MAX(id) FROM payouts")
post a1 /admin/payouts.php "payout_id=$PO2&action=paid&reference=MP261128.0003.D00001" >/dev/null
check "single-admin mode: one admin can send" "$(SQL "SELECT status FROM payouts WHERE id=$PO2")" "paid"
clear_local_config

finish
