<?php
/**
 * Daily housekeeping. Run once a day.
 *
 *   php cron/daily.php
 *
 * - Plan renewal reminders (3 days before a plan ends)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run this script from the command line.\n");
}

require __DIR__ . '/../includes/bootstrap.php';

$reminders = send_renewal_reminders();
echo date('Y-m-d H:i:s') . " renewal reminders sent: $reminders\n";
