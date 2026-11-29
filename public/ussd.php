<?php
/**
 * USSD menu for feature phones (e.g. *123*45#), called by a USSD gateway.
 *
 * Uses the common gateway format (Africa's Talking and others): POST fields
 * sessionId, serviceCode, phoneNumber and text (all input so far, joined by
 * "*"). Replies are plain text starting with "CON " (ask for more input) or
 * "END " (close the session).
 *
 * The gateway must call https://<site>/ussd.php?key=<ussd.secret>. With no
 * secret configured the endpoint is switched off.
 */
require __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: text/plain; charset=utf-8');
$secret = (string) config('ussd.secret');
if ($secret === '' || !hash_equals($secret, query('key'))) {
    http_response_code(404);
    exit('END Not available.');
}
if (!is_post()) {
    http_response_code(405);
    exit('END Use POST.');
}
try {
    echo ussd_reply(input('phoneNumber'), input('text'));
} catch (Throwable $e) {
    error_log('USSD error: ' . $e->getMessage());
    echo 'END Sorry, something went wrong. Please try again later.';
}
