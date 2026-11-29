<?php
/**
 * Operations: error logging and alerts, a record of scheduled job runs, and
 * the health check used by monitoring (public/health.php).
 */

declare(strict_types=1);

// ---------------------------------------------------------------------------
// Errors
// ---------------------------------------------------------------------------
// Uncaught errors are written to storage/logs/errors-YYYY-MM-DD.log with a
// short reference, which the visitor sees on a friendly error page. If
// monitoring.alert_webhook is set (e.g. a Slack or Teams incoming webhook),
// an alert is posted there too, at most once every 10 minutes.

function request_ref(): string
{
    static $ref = null;
    return $ref ??= strtoupper(bin2hex(random_bytes(4)));
}

function install_error_handlers(): void
{
    set_exception_handler(static function (Throwable $e): void {
        report_error(get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine(), $e->getTraceAsString());
        show_error_page();
    });
    register_shutdown_function(static function (): void {
        $err = error_get_last();
        if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
            report_error('Fatal: ' . $err['message'] . ' in ' . $err['file'] . ':' . $err['line']);
            show_error_page();
        }
    });
}

function report_error(string $message, string $trace = ''): void
{
    $where = PHP_SAPI === 'cli' ? 'cli ' . implode(' ', $_SERVER['argv'] ?? []) : (($_SERVER['REQUEST_METHOD'] ?? '') . ' ' . strtok((string) ($_SERVER['REQUEST_URI'] ?? ''), '?'));
    $line = sprintf("[%s] ref %s %s\n  %s\n%s\n", date('Y-m-d H:i:s'), request_ref(), $where, $message, $trace !== '' ? '  ' . str_replace("\n", "\n  ", $trace) . "\n" : '');
    error_log('Agriplex error ref ' . request_ref() . ': ' . $message);
    $dir = (string) config('messaging.log_dir');
    if (is_dir($dir) || @mkdir($dir, 0755, true)) {
        @file_put_contents($dir . '/errors-' . date('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
    }
    send_alert('Error ref ' . request_ref() . ' at ' . $where . ': ' . mb_substr($message, 0, 300));
}

/** Post a short alert to monitoring.alert_webhook, at most once per 10 minutes. */
function send_alert(string $text): void
{
    $hook = (string) config('monitoring.alert_webhook');
    if ($hook === '' || !str_starts_with($hook, 'https://')) {
        return;
    }
    $stamp = (string) config('messaging.log_dir') . '/.last_alert';
    if (is_file($stamp) && filemtime($stamp) > time() - 600) {
        return;
    }
    @touch($stamp);
    $ch = curl_init($hook);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['text' => '[' . config('app_name') . '] ' . $text]),
    ]);
    curl_exec($ch);
    curl_close($ch);
}

function show_error_page(): void
{
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, 'Error (ref ' . request_ref() . "). See storage/logs/errors-" . date('Y-m-d') . ".log\n");
        exit(1);
    }
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    echo '<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Something went wrong</title>'
        . '<div style="font-family:sans-serif;max-width:32rem;margin:3rem auto;padding:0 1rem"><h1>Sorry, something went wrong</h1>'
        . '<p>Please go back and try again. If it keeps happening, contact Agriplex support and give this reference: <strong>' . request_ref() . '</strong></p>'
        . (config('debug') ? '<p style="color:#900">Details are in storage/logs/errors-' . date('Y-m-d') . '.log (shown because debug is on).</p>' : '')
        . '<p><a href="/">Back to Agriplex</a></p></div>';
}

// ---------------------------------------------------------------------------
// Scheduled jobs
// ---------------------------------------------------------------------------

/** How often each job must run (minutes) before the health check reports it late. */
const CRON_EXPECTED_MINUTES = [
    'auto_confirm'  => 30,
    'send_messages' => 10,
    'ai_worker'     => 10,
    'daily'         => 26 * 60,
];

/** Run a scheduled job, record when it ran and whether it succeeded. */
function run_cron_job(string $job, callable $work): void
{
    db()->prepare('INSERT INTO cron_runs (job, started_at, ok) VALUES (?, NOW(), 0) ON DUPLICATE KEY UPDATE started_at = NOW()')->execute([$job]);
    try {
        $message = (string) ($work() ?? 'ok');
        db()->prepare('UPDATE cron_runs SET finished_at = NOW(), ok = 1, message = ? WHERE job = ?')->execute([mb_substr($message, 0, 255), $job]);
    } catch (Throwable $e) {
        db()->prepare('UPDATE cron_runs SET finished_at = NOW(), ok = 0, message = ? WHERE job = ?')->execute([mb_substr($e->getMessage(), 0, 255), $job]);
        throw $e;
    }
}

// ---------------------------------------------------------------------------
// Health check
// ---------------------------------------------------------------------------

/** [healthy, checks] where each check is ['ok' => bool, 'detail' => string]. */
function health_checks(): array
{
    $checks = [];
    try {
        db()->query('SELECT 1');
        $checks['database'] = ['ok' => true, 'detail' => 'connected'];
    } catch (Throwable $e) {
        return [false, ['database' => ['ok' => false, 'detail' => 'cannot connect']]];
    }

    $runs = db()->query('SELECT job, started_at, finished_at, ok, message FROM cron_runs')->fetchAll(PDO::FETCH_UNIQUE);
    foreach (CRON_EXPECTED_MINUTES as $job => $minutes) {
        if ($job === 'ai_worker' && !config('ai.enabled')) {
            continue;
        }
        $r = $runs[$job] ?? null;
        $fresh = $r && $r['finished_at'] && strtotime($r['finished_at']) > time() - $minutes * 60;
        $checks['cron_' . $job] = [
            'ok'     => $fresh && (int) $r['ok'] === 1,
            'detail' => $r ? ((int) $r['ok'] ? 'last ran ' : 'FAILED ') . ($r['finished_at'] ?? $r['started_at']) . ((int) $r['ok'] ? '' : ': ' . $r['message']) : 'never ran',
        ];
    }

    $stuckMessages = (int) db()->query("SELECT COUNT(*) FROM outbound_messages WHERE status = 'queued' AND created_at < NOW() - INTERVAL 15 MINUTE")->fetchColumn();
    $checks['message_queue'] = ['ok' => $stuckMessages === 0, 'detail' => "$stuckMessages message(s) waiting over 15 minutes"];
    $stuckAi = (int) db()->query("SELECT COUNT(*) FROM ai_jobs WHERE status IN ('queued', 'running') AND created_at < NOW() - INTERVAL 15 MINUTE")->fetchColumn();
    $checks['ai_queue'] = ['ok' => $stuckAi === 0, 'detail' => "$stuckAi AI check(s) waiting over 15 minutes"];
    $failedPayouts = (int) db()->query("SELECT COUNT(*) FROM payouts WHERE status = 'pending' AND created_at < NOW() - INTERVAL 3 DAY")->fetchColumn();
    $checks['payouts'] = ['ok' => $failedPayouts === 0, 'detail' => "$failedPayouts payout(s) pending over 3 days"];

    $free = @disk_free_space(dirname(__DIR__));
    if ($free !== false) {
        $checks['disk'] = ['ok' => $free > 1024 ** 3, 'detail' => round($free / 1024 ** 3, 1) . ' GB free'];
    }
    return [!in_array(false, array_column($checks, 'ok'), true), $checks];
}
