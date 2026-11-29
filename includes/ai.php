<?php
/**
 * Client for the Python AI service (ai/server.py), the queue of AI checks and
 * storage of their results.
 *
 * AI checks never block a page: pages add a job to the ai_jobs queue and
 * return at once; cron/ai_worker.php sends the photos to the AI service. If
 * the service is down, jobs are retried and the rest of the app carries on.
 */

declare(strict_types=1);

/**
 * Send an image file to the AI service.
 * $kind: 'grade' (produce quality) or 'diagnose' (crop disease screening).
 * Returns [result|null, error|null].
 */
function ai_analyse(string $kind, string $file, string $crop = ''): array
{
    if (!config('ai.enabled') || !in_array($kind, ['grade', 'diagnose'], true)) {
        return [null, 'AI checks are turned off.'];
    }
    if (!is_file($file) || filesize($file) > 8 * 1024 * 1024) {
        return [null, 'The photo could not be read.'];
    }
    $ch = curl_init(rtrim((string) config('ai.url'), '/') . '/' . $kind);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode(['image_base64' => base64_encode((string) file_get_contents($file)), 'crop' => mb_substr($crop, 0, 80)]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT        => (int) config('ai.timeout', 45),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'X-Agriplex-AI-Token: ' . config('ai.token')],
    ]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($body === false || $code === 0) {
        return [null, 'The AI service is not available right now.'];
    }
    $data = json_decode((string) $body, true);
    if (!is_array($data)) {
        return [null, 'The AI service returned an unexpected response.'];
    }
    if ($code !== 200) {
        return [null, $code === 422 && isset($data['error']) ? (string) $data['error'] : 'The AI check failed.'];
    }
    return [$data, null];
}

/** AI service status for the admin overview. */
function ai_health(): ?array
{
    if (!config('ai.enabled')) {
        return null;
    }
    $ch = curl_init(rtrim((string) config('ai.url'), '/') . '/health');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_TIMEOUT => 3]);
    $body = curl_exec($ch);
    curl_close($ch);
    $data = is_string($body) ? json_decode($body, true) : null;
    return is_array($data) ? $data : null;
}

// ---------------------------------------------------------------------------
// Queue
// ---------------------------------------------------------------------------

const AI_JOB_MAX_ATTEMPTS  = 3;
const AI_JOB_STALE_MINUTES = 5;  // a 'running' job older than this was interrupted
const AI_JOB_RETRY_MINUTES = 1;  // wait before retrying a job that failed because the service was down

/** Folder holding the photos of each storage area. */
function ai_photo_path(string $area, string $photo): ?string
{
    $dir = match ($area) {
        'listing'  => config('uploads.listing_dir'),
        'delivery' => config('transport.photo_dir'),
        'dispute'  => config('storage.dispute_dir'),
        'doctor'   => config('storage.doctor_dir'),
        default    => null,
    };
    return $dir && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $photo) ? $dir . '/' . $photo : null;
}

/**
 * Queue an AI check of a stored photo. $links: any of listing_id, order_id,
 * delivery_event_id, dispute_message_id. Returns the job id, or null when AI
 * checks are off or the rate limit (config limits.ai) has been reached.
 */
function ai_queue(string $kind, string $assessmentKind, string $area, string $photo, string $crop, ?int $userId, array $links = []): ?int
{
    if (!config('ai.enabled') || ai_photo_path($area, $photo) === null) {
        return null;
    }
    $subjects = ['ip' => PHP_SAPI === 'cli' ? 'cli' : client_ip(), 'global' => 'all'] + ($userId ? ['user' => $userId] : []);
    if (!rate_allow('ai', $subjects)) {
        return null;
    }
    db()->prepare('INSERT INTO ai_jobs (kind, assessment_kind, photo_area, photo, crop, user_id, links) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$kind, $assessmentKind, $area, $photo, $crop !== '' ? mb_substr($crop, 0, 80) : null, $userId, $links ? json_encode($links) : null]);
    $jobId = (int) db()->lastInsertId();

    // Under PHP-FPM the job can run straight after the page has been sent.
    // Otherwise (e.g. the built-in server) the worker picks it up.
    if (config('ai.run_after_response', true) && function_exists('fastcgi_finish_request') && PHP_SAPI !== 'cli') {
        register_shutdown_function(static function () use ($jobId): void {
            fastcgi_finish_request();
            ai_run_queue(1, 0, $jobId);
        });
    }
    return $jobId;
}

/** One AI job by id. */
function ai_job(int $jobId): ?array
{
    $s = db()->prepare('SELECT * FROM ai_jobs WHERE id = ?');
    $s->execute([$jobId]);
    return $s->fetch() ?: null;
}

/**
 * Process queued jobs: up to $limit jobs, stopping after $seconds (0 = no time
 * limit). With $onlyId, process just that job if it is still queued.
 * Returns [done, failed].
 */
function ai_run_queue(int $limit = 20, int $seconds = 50, ?int $onlyId = null): array
{
    $pdo = db();
    // Interrupted jobs go back in the queue (or fail after the last attempt).
    $pdo->exec("UPDATE ai_jobs SET status = IF(attempts >= " . AI_JOB_MAX_ATTEMPTS . ", 'failed', 'queued'),
                  error = IF(attempts >= " . AI_JOB_MAX_ATTEMPTS . ", 'Interrupted too many times', error)
                WHERE status = 'running' AND started_at < NOW() - INTERVAL " . AI_JOB_STALE_MINUTES . ' MINUTE');

    $start = time();
    $done = $failed = 0;
    for ($i = 0; $i < $limit && ($seconds === 0 || time() - $start < $seconds); $i++) {
        // Claim one job atomically so two workers never take the same one.
        $claim = $pdo->prepare(
            "UPDATE ai_jobs SET status = 'running', started_at = NOW(), attempts = attempts + 1, id = LAST_INSERT_ID(id)
             WHERE status = 'queued' AND (started_at IS NULL OR started_at < NOW() - INTERVAL " . AI_JOB_RETRY_MINUTES . ' MINUTE)'
            . ($onlyId ? ' AND id = ?' : '') . ' ORDER BY id LIMIT 1'
        );
        $claim->execute($onlyId ? [$onlyId] : []);
        if (!$claim->rowCount()) {
            break;
        }
        $job = ai_job((int) $pdo->lastInsertId());
        ai_process_job($job) ? $done++ : $failed++;
    }
    return [$done, $failed];
}

/** Run one claimed job. Returns true when a result was stored. */
function ai_process_job(array $job): bool
{
    $file = ai_photo_path($job['photo_area'], $job['photo']);
    $links = $job['links'] ? (array) json_decode($job['links'], true) : [];
    [$r, $err] = $file && is_file($file) ? ai_analyse($job['kind'], $file, (string) $job['crop']) : [null, 'The photo is no longer available.'];

    if ($r !== null) {
        $row = ai_store($job['assessment_kind'], $r, (string) $job['crop'], $job['user_id'] !== null ? (int) $job['user_id'] : null, $links);
        db()->prepare("UPDATE ai_jobs SET status = 'done', assessment_id = ?, error = NULL, finished_at = NOW() WHERE id = ?")
            ->execute([$row['id'], $job['id']]);
        ai_forget_photo($job);
        return true;
    }
    // Service down or busy: try again on a later run, up to the attempt limit.
    $retry = $err === 'The AI service is not available right now.' && (int) $job['attempts'] < AI_JOB_MAX_ATTEMPTS;
    db()->prepare('UPDATE ai_jobs SET status = ?, error = ?, finished_at = IF(? = \'failed\', NOW(), NULL) WHERE id = ?')
        ->execute([$retry ? 'queued' : 'failed', mb_substr((string) $err, 0, 255), $retry ? 'queued' : 'failed', $job['id']]);
    if (!$retry) {
        ai_forget_photo($job);
    }
    return false;
}

/** Crop doctor photos are kept only until they have been checked. */
function ai_forget_photo(array $job): void
{
    if ($job['photo_area'] === 'doctor' && ($file = ai_photo_path('doctor', $job['photo']))) {
        @unlink($file);
    }
}

function ai_store(string $assessmentKind, array $r, string $crop, ?int $userId, array $links = []): array
{
    $row = [
        'kind'               => $assessmentKind,
        'user_id'            => $userId,
        'listing_id'         => $links['listing_id'] ?? null,
        'order_id'           => $links['order_id'] ?? null,
        'delivery_event_id'  => $links['delivery_event_id'] ?? null,
        'dispute_message_id' => $links['dispute_message_id'] ?? null,
        'crop'               => $crop !== '' ? mb_substr($crop, 0, 80) : null,
        'method'             => mb_substr((string) ($r['method'] ?? 'unknown'), 0, 20),
        'model'              => isset($r['model']) ? mb_substr((string) $r['model'], 0, 60) : null,
        'grade'              => in_array($r['grade'] ?? null, ['A', 'B', 'C'], true) ? $r['grade'] : null,
        'score'              => isset($r['score']) && is_numeric($r['score']) ? max(0, min(100, (int) $r['score'])) : null,
        'healthy'            => isset($r['healthy']) && is_bool($r['healthy']) ? (int) $r['healthy'] : null,
        'confidence'         => in_array($r['confidence'] ?? '', ['low', 'medium', 'high'], true) ? $r['confidence'] : 'low',
        'summary'            => mb_substr((string) ($r['summary'] ?? ''), 0, 1000),
        'result_json'        => json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ];
    db()->prepare(
        'INSERT INTO ai_assessments (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')'
    )->execute(array_values($row));
    $row['id'] = (int) db()->lastInsertId();
    $row['result'] = $r;
    return $row;
}

function ai_latest(string $column, int $id, string $kind): ?array
{
    if (!in_array($column, ['listing_id', 'order_id', 'delivery_event_id', 'dispute_message_id'], true)) {
        return null;
    }
    $s = db()->prepare("SELECT * FROM ai_assessments WHERE $column = ? AND kind = ? ORDER BY id DESC LIMIT 1");
    $s->execute([$id, $kind]);
    $row = $s->fetch();
    if ($row) {
        $row['result'] = json_decode($row['result_json'], true) ?: [];
    }
    return $row ?: null;
}

function ai_grade_listing_photo(int $listingId, string $photo, int $cropId, int $userId): void
{
    $s = db()->prepare('SELECT name FROM crops WHERE id = ?');
    $s->execute([$cropId]);
    ai_queue('grade', 'listing', 'listing', $photo, (string) $s->fetchColumn(), $userId, ['listing_id' => $listingId]);
}

function ai_grade_dispute_photo(int $orderId, int $messageId, string $photo, int $userId): void
{
    ai_queue('grade', 'dispute', 'dispute', $photo, order_crop_name($orderId), $userId,
        ['order_id' => $orderId, 'dispute_message_id' => $messageId]);
}

/** Crop name for an order (used as context for the AI check). */
function order_crop_name(int $orderId): string
{
    $s = db()->prepare('SELECT c.name FROM orders o JOIN listings l ON l.id = o.listing_id JOIN crops c ON c.id = l.crop_id WHERE o.id = ?');
    $s->execute([$orderId]);
    return (string) $s->fetchColumn();
}

/** Grades as numbers so 'A' > 'B' > 'C' can be compared. */
function grade_rank(?string $g): ?int
{
    return ['A' => 3, 'B' => 2, 'C' => 1][$g] ?? null;
}

/**
 * Small HTML card summarising an AI grade, compared with an expected grade
 * (the seller's listed grade or the grade agreed in the order).
 */
function ai_grade_html(?array $a, ?string $expected = null, string $expectedLabel = 'listed'): string
{
    if (!$a) {
        return '';
    }
    $r = $a['result'];
    $html = '<div class="ai-card"><div class="ai-head">🤖 AI photo check';
    $html .= ' <span class="muted small">(' . e($a['method'] === 'claude' ? 'AI vision' : 'automatic colour check') . ', ' . e($a['confidence']) . ' confidence)</span></div>';
    if ($a['grade']) {
        $html .= '<p><strong>Looks like ' . e(grade_label($a['grade'])) . '</strong>' . ($a['score'] !== null ? ' · score ' . (int) $a['score'] . '/100' : '');
        $exp = grade_rank($expected);
        if ($exp !== null && $expected !== 'ungraded') {
            $diff = grade_rank($a['grade']) - $exp;
            $html .= $diff < 0
                ? ' <span class="badge badge-ai-lower">Lower than ' . e($expectedLabel) . ' ' . e(grade_label($expected)) . '</span>'
                : ' <span class="badge badge-ai-ok">Consistent with ' . e($expectedLabel) . ' ' . e(grade_label($expected)) . '</span>';
        }
        $html .= '</p>';
    }
    $html .= '<p class="small">' . e($a['summary']) . '</p>';
    if (!empty($r['defects'])) {
        $html .= '<ul class="small">';
        foreach (array_slice((array) $r['defects'], 0, 5) as $d) {
            $html .= '<li>' . e((string) $d) . '</li>';
        }
        $html .= '</ul>';
    }
    $html .= '<p class="muted small">A guide to help both sides, not a final inspection.</p></div>';
    return $html;
}
