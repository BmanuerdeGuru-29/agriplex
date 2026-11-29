<?php
/**
 * Run queued AI photo checks (listing, delivery and dispute grading, and the
 * crop doctor). Run every minute; each run works for up to about 50 seconds.
 *
 *   php cron/ai_worker.php          # one run (for cron / Task Scheduler)
 *   php cron/ai_worker.php --loop   # keep running (e.g. under systemd or supervisor)
 *   php cron/ai_worker.php --once   # process what is queued now, then stop (tests)
 *
 * Pages only add jobs to the queue, so a slow or unavailable AI service never
 * holds up a web request. Jobs that fail because the service is down are
 * retried up to 3 times.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run this script from the command line.\n");
}

require __DIR__ . '/../includes/bootstrap.php';

$mode = $argv[1] ?? '';
do {
    run_cron_job('ai_worker', function () use ($mode, &$done, &$failed): string {
        [$done, $failed] = ai_run_queue($mode === '--once' ? 1000 : 20, $mode === '--once' ? 0 : 50);
        if ($done || $failed || $mode !== '--loop') {
            echo date('Y-m-d H:i:s') . " AI checks done: $done, failed or retrying: $failed\n";
        }
        return "done $done, failed or retrying $failed";
    });
    if ($mode === '--loop' && !$done && !$failed) {
        sleep(2);
    }
} while ($mode === '--loop');
