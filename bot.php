<?php
/**
 * Arslonbek Barbershop: navbatga yozilish boti (long polling usuli).
 * Ishga tushirish:  php bot.php
 * To'xtatish:       Ctrl + C
 */

require __DIR__ . '/src/Telegram.php';
require __DIR__ . '/src/Database.php';
require __DIR__ . '/src/Schedule.php';
require __DIR__ . '/src/AdminPanel.php';
require __DIR__ . '/src/Reminders.php';
require __DIR__ . '/src/PageApi.php';
require __DIR__ . '/src/Extras.php';
require __DIR__ . '/src/BookingBot.php';
require __DIR__ . '/src/Publisher.php';

$configFile = __DIR__ . '/config.php';
if (!file_exists($configFile)) {
    exit("config.php topilmadi. config.example.php ni config.php ga nusxalang va tokenni yozing.\n");
}
$config = require $configFile;
date_default_timezone_set($config['timezone']);

if (!is_dir(__DIR__ . '/data')) {
    mkdir(__DIR__ . '/data');
}

$tg  = new Telegram($config['token']);
$db  = new Database(__DIR__ . '/data/bot.sqlite');
$bot = new BookingBot($tg, $db, new Schedule($config), $config);

$me = $tg->request('getMe');
if (empty($me['ok'])) {
    exit("Bot ishga tushmadi. Token to'g'riligini tekshiring.\n");
}
echo "Bot ishga tushdi: @{$me['result']['username']}  (to'xtatish: Ctrl + C)\n";
if (empty($config['admin_id'])) {
    echo "Eslatma: admin_id yozilmagan — yangi navbatlar haqida xabar yuborilmaydi.\n";
}

// Telegram'dagi "Menyu" tugmasida chiqadigan buyruqlar
$tg->request('setMyCommands', ['commands' => [
    ['command' => 'start', 'description' => 'Botni boshlash'],
]]);

// Chatdagi «Ochish» tugmasi sahifani ochadi (faqat ochiq jadval yuklab turilsa ishlaydi)
$pageOn = !empty($config['publish_schedule']) && !empty($config['webapp_url']);
// Serverda (api_url) jadvalni api.php o'zi beradi, GitHub'ga yuklash kerak emas
$publisher = $pageOn && empty($config['api_url']) ? new Publisher(__DIR__) : null;
file_put_contents(__DIR__ . '/data/bot-name.txt', $me['result']['username']);
if ($pageOn) {
    $tg->request('setChatMenuButton', ['menu_button' => [
        'type' => 'web_app', 'text' => 'Ochish', 'web_app' => ['url' => $config['webapp_url']],
    ]]);
}

$offset = 0;
while (true) {
    // Eslatmalar, ertalabki ro'yxat va bazaning kunlik nusxasi
    $bot->tick(__DIR__ . '/data/backup');
    $publisher?->update($bot->publicSchedule(
        $me['result']['username'],
        trim((string) @file_get_contents(__DIR__ . '/data/api-url.txt')) // tunnel manzili, run-tunnel.ps1 yozadi
    ));

    // Yangi xabarlarni so'raymiz (20 soniyagacha kutadi)
    $updates = $tg->request('getUpdates', ['offset' => $offset, 'timeout' => 20]);

    if (empty($updates['ok'])) {
        sleep(3); // internet uzilsa, biroz kutib qayta urinamiz
        continue;
    }

    foreach ($updates['result'] as $update) {
        $offset = $update['update_id'] + 1;

        $from = $update['message']['from'] ?? $update['callback_query']['from'] ?? [];
        $what = $update['message']['text'] ?? (isset($update['message']['contact']) ? '[kontakt]' : null)
            ?? (isset($update['message']['web_app_data']) ? '[oyna]' : null)
            ?? (isset($update['callback_query']) ? '[tugma] ' . $update['callback_query']['data'] : '[boshqa]');
        echo '[' . date('H:i:s') . '] ' . ($from['first_name'] ?? '?') . ": {$what}\n";

        try {
            $bot->handleUpdate($update);
        } catch (Throwable $e) {
            // Bitta xato butun botni to'xtatib qo'ymasligi uchun
            echo "XATO: {$e->getMessage()} ({$e->getFile()}:{$e->getLine()})\n";
        }
    }
}
