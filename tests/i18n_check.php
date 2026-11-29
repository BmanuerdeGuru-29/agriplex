<?php
/**
 * Translation check: every English key must exist in chiShona and isiNdebele,
 * with the same {placeholders}. Run by tests/run.sh and CI.
 *
 *   php tests/i18n_check.php
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
$en = require __DIR__ . '/../lang/en.php';
$fail = 0;
foreach (['sn' => 'chiShona', 'nd' => 'isiNdebele'] as $code => $name) {
    $tr = require __DIR__ . "/../lang/$code.php";
    foreach (array_diff_key($en, $tr) as $key => $_) {
        echo "MISSING  $code  $key\n";
        $fail++;
    }
    foreach (array_diff_key($tr, $en) as $key => $_) {
        echo "UNUSED   $code  $key (not in en.php)\n";
        $fail++;
    }
    foreach (array_intersect_key($tr, $en) as $key => $text) {
        preg_match_all('/\{\w+\}/', $en[$key], $a);
        preg_match_all('/\{\w+\}/', $text, $b);
        sort($a[0]);
        sort($b[0]);
        if ($a[0] !== $b[0]) {
            echo "PLACEHOLDERS  $code  $key: expected " . implode(' ', $a[0]) . ', got ' . implode(' ', $b[0]) . "\n";
            $fail++;
        }
    }
    printf("%s: %d of %d keys\n", $name, count(array_intersect_key($tr, $en)), count($en));
}
exit($fail ? 1 : 0);
