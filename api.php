<?php
/**
 * Sahifa (docs/index.html) shu manzildan navbatlarni oladi va o'zgartiradi.
 * Ishga tushirish:  php -S 127.0.0.1:8787 -t docs api.php   (Windows'da deploy/windows/run-tunnel.ps1 yoqadi)
 *
 * Har bir so'rovda Telegram imzosi tekshiriladi. Bu skript hech qachon false qaytarmaydi,
 * shuning uchun papkadagi fayllar tashqariga berilmaydi.
 */
ini_set('display_errors', '0');

$config = require __DIR__ . '/config.php';
date_default_timezone_set($config['timezone']);
foreach (['Telegram', 'Database', 'Schedule', 'AdminPanel', 'Reminders', 'PageApi', 'Extras', 'BookingBot', 'InitData'] as $file) {
    require __DIR__ . "/src/{$file}.php";
}

function answer(int $code, array $data): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Javobni faqat o'z sahifamiz o'qiy oladi
$url = parse_url($config['webapp_url'] ?? '');
header('Access-Control-Allow-Origin: ' . ($url['scheme'] ?? 'https') . '://' . ($url['host'] ?? 'localhost') . (isset($url['port']) ? ":{$url['port']}" : ''));
header('Vary: Origin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    // Galereya rasmlari: faqat data/gallery dagi tasodifiy nomli .jpg, boshqa fayl berilmaydi
    $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    if (preg_match('#^/g/([0-9a-f]{16}\.jpg)$#', $path, $m)) {
        $file = ($config['gallery_dir'] ?? __DIR__ . '/data/gallery') . '/' . $m[1];
        if (!is_file($file)) {
            answer(404, ['ok' => false]);
        }
        header('Content-Type: image/jpeg');
        header('Cache-Control: public, max-age=604800, immutable'); // nom o'zgarmaydi, o'chirilsa yangisi boshqa nom
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . filesize($file));
        readfile($file);
        exit;
    }
    if (parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) === '/jadval' && !empty($config['api_url'])) {
        // Ochiq jadval: faqat bo'sh/band, ism va telefonsiz
        $bot = new BookingBot(new Telegram($config['token']), new Database(__DIR__ . '/data/bot.sqlite'), new Schedule($config), $config);
        answer(200, json_decode($bot->publicSchedule(trim((string) @file_get_contents(__DIR__ . '/data/bot-name.txt')), $config['api_url']), true));
    }
    answer(200, ['service' => 'navbat']); // ishlab turganini tekshirish uchun
}
$body = file_get_contents('php://input', false, null, 0, 16385);
$in   = strlen($body) <= 16384 ? json_decode($body, true) : null;
$user = is_array($in) && is_string($in['initData'] ?? null) ? InitData::user($in['initData'], $config['token'], time()) : null;
if ($user === null) {
    answer(401, ['ok' => false, 'error' => 'Botdan qayta oching']);
}

ob_start(); // Telegram.php xatolarni ekranga yozadi, javobga aralashmasin
try {
    $bot    = new BookingBot(new Telegram($config['token']), new Database(__DIR__ . '/data/bot.sqlite'), new Schedule($config), $config);
    $result = $bot->page($user, $in);
    ob_end_clean();
    answer(200, $result);
} catch (Throwable $e) {
    ob_end_clean(); // xato bo'lsa ham javob toza JSON bo'lib qolsin
    error_log("api: {$e->getMessage()} ({$e->getFile()}:{$e->getLine()})");
    answer(500, ['ok' => false, 'error' => "Xatolik bo'ldi. Botdan urinib ko'ring."]);
}
