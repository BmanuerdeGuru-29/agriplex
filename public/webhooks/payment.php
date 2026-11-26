<?php
/**
 * Payment partner webhook endpoint.
 * The partner POSTs signed events here (payment captured / failed).
 * Signature verification and idempotency are handled in includes/escrow.php.
 */
require __DIR__ . '/../../includes/bootstrap.php';

header('Content-Type: application/json');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'method not allowed']);
    exit;
}

$raw = (string) file_get_contents('php://input');
$headers = function_exists('getallheaders') ? getallheaders() : [];
if (!$headers) {
    foreach ($_SERVER as $k => $v) {
        if (str_starts_with($k, 'HTTP_')) {
            $headers[str_replace('_', '-', substr($k, 5))] = $v;
        }
    }
}

try {
    [$code, $message] = handle_payment_webhook($raw, $headers);
} catch (Throwable $e) {
    error_log('Payment webhook error: ' . $e->getMessage());
    $code = 500;
    $message = 'internal error';
}

http_response_code($code);
echo json_encode(['status' => $code === 200 ? 'ok' : 'error', 'message' => $message]);
