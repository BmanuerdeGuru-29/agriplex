<?php
/**
 * Health check for uptime monitoring (UptimeRobot, Better Stack, a load
 * balancer...). Returns HTTP 200 with {"status":"ok"} when everything is
 * fine, 503 otherwise.
 *
 * With ?key=<monitoring.health_key> it also lists each check: database,
 * scheduled jobs, message and AI queues, old pending payouts, disk space.
 */
require __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');
[$ok, $checks] = health_checks();
http_response_code($ok ? 200 : 503);
$key = (string) config('monitoring.health_key');
$out = ['status' => $ok ? 'ok' : 'problem'];
if ($key !== '' && hash_equals($key, query('key'))) {
    $out['checks'] = $checks;
    $out['time'] = date('c');
}
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
