<?php
/**
 * Send queued SMS / WhatsApp notifications. Run every minute or so.
 *
 *   php cron/send_messages.php
 *
 * Failed messages are retried on later runs, up to 3 attempts.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run this script from the command line.\n");
}

require __DIR__ . '/../includes/bootstrap.php';

run_cron_job('send_messages', function (): string {
    [$sent, $failed] = send_queued_messages(200);
    echo date('Y-m-d H:i:s') . " sent $sent, failed $failed (driver: " . config('messaging.driver') . ")\n";
    return "sent $sent, failed $failed";
});
