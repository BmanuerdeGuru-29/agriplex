<?php
/**
 * PHP unit tests for functions that need no database or web server.
 * No framework needed:
 *
 *   php tests/unit/run.php
 *
 * Add a test by adding a function named test_*() to a file in tests/unit/.
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/../../includes/bootstrap.php';

$GLOBALS['unit'] = ['pass' => 0, 'fail' => 0, 'test' => ''];

function eq($expected, $actual, string $what = ''): void
{
    if ($expected === $actual) {
        $GLOBALS['unit']['pass']++;
        return;
    }
    $GLOBALS['unit']['fail']++;
    printf("FAIL  %s%s\n      expected %s\n      got      %s\n", $GLOBALS['unit']['test'], $what !== '' ? " ($what)" : '',
        var_export($expected, true), var_export($actual, true));
}

function throws(callable $fn, string $what = ''): void
{
    try {
        $fn();
        eq('an exception', 'no exception', $what);
    } catch (Throwable $e) {
        $GLOBALS['unit']['pass']++;
    }
}

foreach (glob(__DIR__ . '/test_*.php') as $file) {
    require $file;
}
foreach (get_defined_functions()['user'] as $fn) {
    if (str_starts_with($fn, 'test_')) {
        $GLOBALS['unit']['test'] = $fn;
        $fn();
    }
}
printf("-- php unit: %d passed, %d failed\n", $GLOBALS['unit']['pass'], $GLOBALS['unit']['fail']);
exit($GLOBALS['unit']['fail'] ? 1 : 0);
