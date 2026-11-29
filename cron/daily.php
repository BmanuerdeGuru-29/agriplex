<?php
/**
 * Daily housekeeping. Run once a day.
 *
 *   php cron/daily.php
 *
 * - Plan renewal reminders (3 days before a plan ends)
 * - Remove login-attempt records older than a day, and rate-limit counters older than a week
 * - Delete crop doctor photos left behind by interrupted AI checks
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run this script from the command line.\n");
}

require __DIR__ . '/../includes/bootstrap.php';

$reminders = send_renewal_reminders();
echo date('Y-m-d H:i:s') . " renewal reminders sent: $reminders\n";
echo date('Y-m-d H:i:s') . ' old login records removed: ' . prune_login_attempts() . "\n";
echo date('Y-m-d H:i:s') . ' old rate-limit counters removed: ' . prune_rate_events() . "\n";

$stale = 0;
foreach (glob(config('storage.doctor_dir') . '/*.{webp,jpg}', GLOB_BRACE) ?: [] as $f) {
    if (filemtime($f) < time() - 86400 && @unlink($f)) {
        $stale++;
    }
}
echo date('Y-m-d H:i:s') . " leftover crop doctor photos removed: $stale\n";
