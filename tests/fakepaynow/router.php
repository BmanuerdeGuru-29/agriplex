<?php
// Started by tests/run.sh: php -S 127.0.0.1:8001 tests/fakepaynow/router.php
// Fake Paynow endpoint for local testing. Verifies the request hash exactly as
// Paynow's protocol defines it and answers with a hashed URL-encoded response.
$key = 'test-integration-key';
$hash = function (array $f) use ($key): string {
    $s = '';
    foreach ($f as $k => $v) { if (strtolower($k) !== 'hash') { $s .= $v; } }
    return strtoupper(hash('sha512', $s . strtolower($key)));
};
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
file_put_contents(getenv("AGRIPLEX_FAKE_PAYNOW_LOG") ?: sys_get_temp_dir() . "/agriplex_fake_paynow.txt", $path . "\n" . file_get_contents('php://input'));

$expectOrder = ['resulturl', 'returnurl', 'reference', 'amount', 'id', 'additionalinfo', 'authemail', 'status'];
if ($path === '/interface/remotetransaction') {
    $expectOrder = array_merge($expectOrder, ['phone', 'method']);
}
$expectOrder[] = 'hash';

if (array_keys($_POST) !== $expectOrder) {
    $resp = ['status' => 'Error', 'error' => 'Bad field order: ' . implode(',', array_keys($_POST))];
} elseif (($_POST['hash'] ?? '') !== $hash($_POST)) {
    $resp = ['status' => 'Error', 'error' => 'Invalid hash'];
} elseif ($_POST['id'] !== '12345') {
    $resp = ['status' => 'Error', 'error' => 'Invalid Id.'];
} else {
    $resp = ['status' => 'Ok'];
    if ($path === '/interface/initiatetransaction') {
        $resp['browserurl'] = 'https://www.paynow.co.zw/Payment/ConfirmPayment/9999';
    } else {
        $resp['instructions'] = 'Dial *151*2*4# and enter your EcoCash PIN';
    }
    $resp['pollurl'] = 'https://www.paynow.co.zw/Interface/CheckPayment/?guid=test-' . $_POST['reference'];
    $resp['hash'] = $hash($resp);
}
header('Content-Type: text/plain');
echo http_build_query($resp);
