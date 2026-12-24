<?php
// Hamma testlar: php tests/run.php
// Soxta Telegram va vaqtinchalik baza bilan ishlaydi: haqiqiy bazaga, tokenga va mijozlarga tegmaydi.
$root = dirname(__DIR__);
$tmp  = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'barbershop-test-' . getmypid();
$ok   = true;
foreach ([
    'test_all.php'  => [$root, "$tmp-all.sqlite", "$tmp-days.json"],
    'test_page.php' => [$root, "$tmp-page.sqlite"],
    'test_extras.php' => [$root, "$tmp-extras.sqlite"],
] as $file => $args) {
    echo "== $file\n";
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . "/$file") . ' ' . implode(' ', array_map('escapeshellarg', $args)), $code);
    $ok = $ok && $code === 0;
}
foreach (glob("$tmp*") ?: [] as $f) @unlink($f);
echo $ok ? "\nHAMMA TESTLAR O'TDI\n" : "\nXATO BOR: yuqoriga qarang\n";
exit($ok ? 0 : 1);
