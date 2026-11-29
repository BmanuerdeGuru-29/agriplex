<?php
/**
 * Incoming SMS keywords (PRICES, ORDERS, LISTINGS, STOP, HELP; see
 * sms_reply() in includes/channels.php). Point your Twilio number's
 * "A message comes in" webhook here. Requests are checked against Twilio's
 * signature, and the reply is sent back as TwiML.
 */
require __DIR__ . '/../../includes/bootstrap.php';

if (!is_post()) {
    http_response_code(405);
    exit;
}
$token = (string) config('messaging.twilio.auth_token');
$url = rtrim((string) config('app_url'), '/') . url('/webhooks/sms.php');
if (!twilio_signature_valid($url, $_POST, (string) ($_SERVER['HTTP_X_TWILIO_SIGNATURE'] ?? ''), $token)) {
    http_response_code(403);
    exit;
}
header('Content-Type: text/xml; charset=utf-8');
try {
    $reply = sms_reply(input('From'), input('Body'));
} catch (Throwable $e) {
    error_log('SMS webhook error: ' . $e->getMessage());
    $reply = 'Sorry, something went wrong. Please try again later.';
}
echo '<?xml version="1.0" encoding="UTF-8"?><Response><Message>' . htmlspecialchars(mb_substr($reply, 0, 600), ENT_XML1) . '</Message></Response>';
