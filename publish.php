<?php
/**
 * data/publish-next.json ni GitHub'dagi "jadval" tarmog'iga yuklaydi. Botning o'zi ishga tushiradi.
 * Tarmoqda doim bitta fayl va bitta commit turadi, "main" ga tegmaydi.
 * Natija: data/publish.log
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
const BRANCH = 'jadval';

chdir(__DIR__);
putenv('GIT_TERMINAL_PROMPT=0');   // parol so'rab osilib qolmasin
putenv('GCM_INTERACTIVE=never');

function git(array $args, string $input = ''): string
{
    $process = proc_open(array_merge(['git'], $args), [['pipe', 'r'], ['pipe', 'w'], ['redirect', 1]], $pipes);
    fwrite($pipes[0], $input);
    fclose($pipes[0]);
    $output = trim(stream_get_contents($pipes[1]));
    fclose($pipes[1]);
    if (proc_close($process) !== 0) {
        throw new RuntimeException("git {$args[0]}: {$output}");
    }
    return $output;
}

$lock = fopen('data/publish.lock', 'c');
if (!flock($lock, LOCK_EX | LOCK_NB)) {
    exit; // oldingi yuklash tugamagan, bot keyinroq qayta chaqiradi
}

try {
    $json   = file_get_contents('data/publish-next.json');
    $blob   = git(['hash-object', '-w', '--stdin'], $json);
    $tree   = git(['mktree'], "100644 blob {$blob}\tjadval.json\n");
    $commit = git(['-c', 'user.name=barbershop-bot', '-c', 'user.email=bot@localhost', 'commit-tree', $tree, '-m', "Bo'sh vaqtlar"]);
    git(['-c', 'http.lowSpeedLimit=1', '-c', 'http.lowSpeedTime=20', 'push', '--force', 'origin', "{$commit}:refs/heads/" . BRANCH]);

    file_put_contents('data/published.json', $json, LOCK_EX);
    $result = 'OK';
} catch (Throwable $e) {
    $result = 'XATO ' . $e->getMessage();
}
file_put_contents('data/publish.log', date('Y-m-d H:i:s') . " {$result}\n");
