<?php
/**
 * Client for the Python AI service (ai/server.py) and storage of its results.
 *
 * AI checks never block a user action: if the service is down or slow, the
 * photo is saved as usual and the check is simply skipped.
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

/**
 * Run an AI check on a stored photo and save the result.
 * $links: any of listing_id, order_id, delivery_event_id, dispute_message_id.
 * Returns the saved assessment row, or null if the check was skipped.
 */
function ai_check_and_store(string $kind, string $assessmentKind, string $file, string $crop, ?int $userId, array $links = []): ?array
{
    [$r, $err] = ai_analyse($kind, $file, $crop);
    if ($r === null) {
        return null;
    }
    return ai_store($assessmentKind, $r, $crop, $userId, $links);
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
    ai_check_and_store('grade', 'listing', config('uploads.listing_dir') . '/' . $photo, (string) $s->fetchColumn(), $userId, ['listing_id' => $listingId]);
}

function ai_grade_dispute_photo(int $orderId, int $messageId, string $photo, int $userId): void
{
    ai_check_and_store('grade', 'dispute', config('storage.dispute_dir') . '/' . $photo, order_crop_name($orderId), $userId,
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
