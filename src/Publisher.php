<?php

/**
 * Ochiq jadvalni (faqat bo'sh/band) GitHub'ga yuklab turadi, sahifa uni o'sha yerdan o'qiydi.
 * Yuklash publish.php da, alohida jarayonda boradi: bot internetni kutib to'xtab qolmaydi.
 */
class Publisher
{
    private const PAUSE = 30; // soniya: ketma-ket o'zgarishlar bitta yuklashga yig'iladi

    private int $startedAt = 0;

    public function __construct(private string $root)
    {
    }

    public function update(string $json): void
    {
        // published.json: oxirgi muvaffaqiyatli yuklangan jadval
        $published = @file_get_contents("{$this->root}/data/published.json");
        if ($json === $published || time() - $this->startedAt < self::PAUSE) {
            return;
        }
        $this->startedAt = time();
        file_put_contents("{$this->root}/data/publish-next.json", $json, LOCK_EX);

        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("{$this->root}/publish.php");
        pclose(popen(
            PHP_OS_FAMILY === 'Windows' ? "start /B \"\" {$command} >NUL 2>&1" : "{$command} >/dev/null 2>&1 &",
            'r'
        ));
    }
}
