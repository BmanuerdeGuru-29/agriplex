<?php
// Unit tests for money, security and text helpers. Run with: php tests/unit/run.php

function test_to_cents(): void
{
    eq(1250, to_cents('12.5'));
    eq(1234, to_cents('12.34'));
    eq(101, to_cents('1.005'), 'third decimal rounds half up');
    eq(100, to_cents('1.004'));
    eq(30, to_cents(0.1 + 0.2), 'float noise');
    eq(-346, to_cents('-3.457'));
    eq(700, to_cents(7));
    eq(0, to_cents(null));
    eq(123456789, to_cents('1,234,567.89'));
    eq(50, to_cents('.5'));
    throws(fn () => to_cents('abc'), 'not a number');
    throws(fn () => to_cents('1.2.3'), 'two points');
}

function test_money_maths(): void
{
    eq('12.34', cents_to_decimal(1234));
    eq('0.05', cents_to_decimal(5));
    eq('-1.50', cents_to_decimal(-150));
    eq(50, cents_percent(1999, 2.5), '2.5% of 19.99');
    eq(750, cents_percent(37500, 2), '2% of 375');
    eq(2566, line_total_cents('7.33', '3.5'), '25.655 rounds up');
    eq(25655, line_total_cents('7.33', '35'));
    eq('0.30', money_sum('0.10', '0.20'));
    eq('7.65', money_sum('7.50', '0.15'));
    eq('US$1,234,567.50', money('1234567.5'));
    eq('US$0.00', money(null));
    eq('-US$5.00', money('-5'));
    eq(true, amounts_equal('10.00', 10.0));
    eq(false, amounts_equal('10.00', '10.01'));
}

function test_safe_next(): void
{
    eq('/orders.php?id=3', safe_next('/orders.php?id=3'));
    eq('', safe_next('//evil.example'));
    eq('', safe_next('/\\evil.example'));
    eq('', safe_next("/\t/evil.example"));
    eq('', safe_next('https://evil.example'));
    eq('', safe_next('orders.php'));
}

function test_phone_numbers(): void
{
    eq('0771234567', normalise_zw_mobile('+263 77 123 4567'));
    eq('0771234567', normalise_zw_mobile('00263771234567'));
    eq('0712345678', normalise_zw_mobile('071-234-5678'));
    eq(null, normalise_zw_mobile('0791234567'), '079 is not a mobile prefix');
    eq(null, normalise_zw_mobile('12345'));
    eq('+263771234567', e164_zw('0771234567'));
    eq('+26377***4567', mask_phone('+263771234567'));
    eq('***', mask_phone('x'));
}

function test_redact_codes(): void
{
    eq('Agriplex code: ******. Use it', redact_codes('Agriplex code: 123456. Use it'));
    eq('Order #123456 paid', redact_codes('Order #123456 paid'), 'other numbers kept');
}

function test_totp(): void
{
    // RFC 6238 test secret "12345678901234567890" (SHA-1); at T=59s the 8-digit code is 94287082.
    $secret = base32_encode('12345678901234567890');
    eq('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', $secret);
    eq('12345678901234567890', base32_decode($secret));
    eq('12345678901234567890', base32_decode(strtolower(implode(' ', str_split($secret, 4)))), 'spaces and case ignored');
    eq('287082', totp_code($secret, 1), 'last 6 digits of the RFC vector');
    $now = intdiv(time(), 30);
    eq($now, totp_match($secret, totp_code($secret)));
    eq($now - 1, totp_match($secret, totp_code($secret, $now - 1)), 'one step of clock drift');
    eq(null, totp_match($secret, totp_code($secret, $now - 3)), 'too old');
    eq(null, totp_match($secret, totp_code($secret), $now), 'already used');
    eq(null, totp_match($secret, 'abcdef'));
    eq(32, strlen(totp_new_secret()));
}

function test_secret_encryption(): void
{
    $GLOBALS['config']['app_key'] = 'unit-test-key-0123456789abcdef0123';
    $enc = secret_encrypt('JBSWY3DPEHPK3PXP');
    eq('v1:', substr($enc, 0, 3));
    eq(false, str_contains($enc, 'JBSWY3DP'), 'not readable');
    eq('JBSWY3DPEHPK3PXP', secret_decrypt($enc));
    eq(false, secret_encrypt('x') === secret_encrypt('x'), 'random IV');
    $tampered = substr($enc, 0, -2) . (substr($enc, -2) === 'AA' ? 'BB' : 'AA');
    eq(null, secret_decrypt($tampered), 'tampering detected');
    $GLOBALS['config']['app_key'] = 'a-different-key-0123456789abcdef01';
    eq(null, secret_decrypt($enc), 'wrong key');
    $GLOBALS['config']['app_key'] = '';
    eq('plain:abc', secret_encrypt('abc'), 'development fallback');
    eq('abc', secret_decrypt('plain:abc'));
}

function test_csv_cell(): void
{
    eq('"Tendai Moyo"', csv_cell('Tendai Moyo'));
    eq('"\'=HYPERLINK(1)"', csv_cell('=HYPERLINK(1)'), 'formula neutralised');
    eq('"say ""hi"""', csv_cell('say "hi"'));
    eq('AGP42', payout_ref(42));
}

function test_twilio_signature(): void
{
    $url = 'https://example.com/webhooks/sms.php';
    $post = ['From' => '+263771234567', 'Body' => 'PRICES'];
    $data = $url . 'BodyPRICES' . 'From+263771234567'; // fields sorted by name
    $sig = base64_encode(hash_hmac('sha1', $data, 'secret-token', true));
    eq(true, twilio_signature_valid($url, $post, $sig, 'secret-token'));
    eq(false, twilio_signature_valid($url, $post + ['x' => '1'], $sig, 'secret-token'), 'extra field');
    eq(false, twilio_signature_valid($url, $post, $sig, 'other-token'), 'wrong token');
    eq(false, twilio_signature_valid($url, $post, $sig, ''), 'no token configured');
}

function test_photo_names(): void
{
    eq('abc-t.webp', photo_thumb_name('abc.webp'));
    eq(null, ai_photo_path('listing', '../../etc/passwd'));
    eq(null, ai_photo_path('nowhere', str_repeat('a', 32) . '.webp'));
}

function test_session_limits(): void
{
    [$idle, $max] = session_limits('admin');
    eq(30 * 60, $idle);
    eq(12 * 3600, $max);
    [$idle] = session_limits('farmer');
    eq(12 * 3600, $idle);
}
