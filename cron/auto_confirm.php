<?php
/**
 * Order deadlines. Run every 15 minutes or so.
 *
 * - Release escrow for delivered orders whose buyer confirmation window has
 *   passed without a dispute (after a reminder).
 * - Remind buyers to pay, and cancel orders not paid in time (the stock
 *   returns to the listing).
 *
 *   php cron/auto_confirm.php
 *
 * Windows Task Scheduler:  C:\xampp\php\php.exe C:\path\to\agriplex\cron\auto_confirm.php
 * Linux cron (every 15 min): php /path/to/agriplex/cron/auto_confirm.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run this script from the command line.\n");
}

require __DIR__ . '/../includes/bootstrap.php';

run_cron_job('auto_confirm', function (): string {
    $n = auto_confirm_due_orders();
    echo date('Y-m-d H:i:s') . " auto-confirmed $n order(s)\n";
    $r = send_pay_reminders();
    $x = expire_unpaid_orders();
    echo date('Y-m-d H:i:s') . " payment reminders sent: $r, unpaid orders cancelled: $x\n";
    return "released $n, reminded $r, cancelled $x";
});
