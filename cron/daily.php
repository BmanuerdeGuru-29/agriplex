<?php
/**
 * Daily housekeeping. Run once a day.
 *
 *   php cron/daily.php
 *
 * - Plan renewal reminders (3 days before a plan ends)
 * - Remove login-attempt records older than a day, and rate-limit counters older than a week
 * - Delete crop doctor photos left behind by interrupted AI checks
 * - Remove personal data no longer needed: old message logs, the text of old
 *   SMS messages, used SMS codes
 * - Delete error logs older than 30 days
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run this script from the command line.\n");
}

require __DIR__ . '/../includes/bootstrap.php';

run_cron_job('daily', function (): string {
    $out = [];
    $out[] = 'renewal reminders sent: ' . send_renewal_reminders();
    $out[] = 'old login records removed: ' . prune_login_attempts();
    $out[] = 'old rate-limit counters removed: ' . prune_rate_events();

    $stale = 0;
    foreach (glob(config('storage.doctor_dir') . '/*.{webp,jpg}', GLOB_BRACE) ?: [] as $f) {
        if (filemtime($f) < time() - 86400 && @unlink($f)) {
            $stale++;
        }
    }
    $out[] = "leftover crop doctor photos removed: $stale";
    $out[] = 'personal data pruned: ' . prune_message_data();

    $logs = 0;
    foreach (glob(config('messaging.log_dir') . '/errors-*.log') ?: [] as $f) {
        if (filemtime($f) < time() - 30 * 86400 && @unlink($f)) {
            $logs++;
        }
    }
    $out[] = "old error logs removed: $logs";

    foreach ($out as $line) {
        echo date('Y-m-d H:i:s') . " $line\n";
    }
    return implode('; ', $out);
});
