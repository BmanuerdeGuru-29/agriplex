<?php
/** Record a click to a partner (input supplier) and send the user to their website. */
require __DIR__ . '/../includes/bootstrap.php';

$url = record_supplier_click(query_int('p'), user_id(), query('src', 'unknown'));
if ($url === null) {
    abort(404, 'This partner link is not available.');
}
header('Location: ' . $url, true, 302);
exit;
