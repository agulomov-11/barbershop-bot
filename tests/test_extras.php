<?php
// Ikkinchi bosqich: sodiqlik, kelmadi, baho, hisobot, hammaga xabar, kutish ro'yxati, galereya.
// Soxta Telegram va vaqtinchalik baza bilan ishlaydi.
[$_, $dir, $tmp] = $argv;
foreach (['Telegram', 'Database', 'Schedule', 'AdminPanel', 'Reminders', 'PageApi', 'Extras', 'InitData', 'BookingBot'] as $c) require "$dir/src/$c.php";
date_default_timezone_set('Asia/Tashkent');
error_reporting(E_ALL);
set_error_handler(function ($n, $m, $f, $l) { throw new ErrorException("$m ($f:$l)"); });

class Fake extends Telegram
{
    public array $log = []; public array $blocked = []; public bool $offline = false; public ?string $photo = null; public array $bad = [];
    function __construct() {}
    function request(string $m, array $p = []): array
    {
        $this->log[] = [$m, $p];
        if (in_array($m, ['sendMessage', 'editMessageText'], true) && @simplexml_load_string('<r>' . ($p['text'] ?? '') . '</r>') === false) $this->bad[] = $p['text'];
        foreach ($p['reply_markup']['inline_keyboard'] ?? [] as $row) foreach ($row as $b) if (isset($b['callback_data']) && strlen($b['callback_data']) > 64) $this->bad[] = $b['callback_data'];
        if ($this->offline) return [];
        if ($m === 'getFile') return ['ok' => true, 'result' => ['file_path' => 'photos/a.jpg']];
        return in_array($p['chat_id'] ?? 0, $this->blocked, true) ? ['ok' => false, 'error_code' => 403, 'description' => 'blocked'] : ['ok' => true];
    }
    function download(string $path): ?string { return $this->photo; }
    function to(int $id): array { return array_values(array_map(fn($l) => $l[1], array_filter($this->log, fn($l) => ($l[1]['chat_id'] ?? 0) === $id && $l[0] === 'sendMessage'))); }
    function edits(): array { return array_values(array_map(fn($l) => $l[1]['text'], array_filter($this->log, fn($l) => $l[0] === 'editMessageText'))); }
}

$n = 0; $bad = 0;
function check(string $t, bool $ok) { global $n, $bad; $n++; if (!$ok) { $bad++; echo "XATO $t\n"; } }

$c = require "$dir/config.example.php";
$c['admin_id'] = '900, 901'; $c['webapp_url'] = 'https://x.test/p/'; $c['publish_schedule'] = true;
$c['gallery_dir'] = "$tmp-gallery";
foreach (array_merge(glob("$tmp*") ?: [], glob("$tmp-gallery/*") ?: []) as $f) is_file($f) && unlink($f);

// ---------- Eski baza yangilanadi, eski navbatlarga baho so'ralmaydi ----------
$old = new PDO("sqlite:$tmp");
$old->exec("CREATE TABLE bookings (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, name TEXT NOT NULL, username TEXT, phone TEXT NOT NULL DEFAULT '', note TEXT, service TEXT NOT NULL DEFAULT '', price INTEGER, minutes INTEGER NOT NULL, date TEXT NOT NULL, time TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'active', cancelled_by TEXT, changes INTEGER NOT NULL DEFAULT 0, coming INTEGER NOT NULL DEFAULT 0, day_reminded INTEGER NOT NULL DEFAULT 0, reminded INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL)");
$old->exec("INSERT INTO bookings (user_id, name, phone, service, price, minutes, date, time, created_at) VALUES (5, 'Eski', '+998900000005', 'Soch olish', 30000, 60, '2026-12-20', '10:00', 'x')");
$old = null;
$db = new Database($tmp); $db2 = new Database($tmp); // ikkinchi ulanish ustunni qayta qo'shmaydi
$row = $db->booking(1);
check('eski baza yangilandi', $row['rate_asked'] === 1 && $row['visit'] === null && $row['discount'] === 0 && $row['name'] === 'Eski');

$tg = new Fake;
function at(string $t) { global $bot, $tg, $db, $c; $bot = new BookingBot($tg, $db, new Schedule($c, new DateTimeImmutable($t)), $c); }
function call(int $id, array $in) { global $bot, $tg, $r; $tg->log = []; return $r = $bot->page(['id' => $id, 'username' => "u$id"], $in); }
function past(int $user, string $date, string $service = 'Soch olish', int $price = 30000, array $more = []): int {
    global $db; return $db->addBooking($more + ['user_id' => $user, 'name' => "M$user", 'phone' => "+99890000000$user", 'service' => $service, 'price' => $price, 'minutes' => 60, 'date' => $date, 'time' => '10:00']);
}
function asked(int $id): int { global $tg; return count(array_filter($tg->to($id), fn($p) => str_contains($p['text'], 'Xizmat yoqdimi'))); }
function upd(int $from, array $msg) { global $bot, $tg; $tg->log = []; $bot->handleUpdate(['message' => $msg + ['chat' => ['id' => $from, 'type' => 'private'], 'from' => ['id' => $from, 'first_name' => 'A']]]); }
function press(int $from, string $data) { global $bot, $tg; $tg->log = []; $bot->handleUpdate(['callback_query' => ['id' => 'q', 'data' => $data, 'from' => ['id' => $from], 'message' => ['message_id' => 1, 'chat' => ['id' => $from]]]]); }

// ---------- Sodiqlik ----------
at('2026-12-21 09:00'); // dushanba
$form = ['action' => 'book', 'svc' => 0, 'date' => '2026-12-22', 'time' => '15:00', 'name' => 'Jasur', 'phone' => '90 123 45 67'];
call(1, ['action' => 'load']); check('yangi mijoz: 0/5', $r['loy']['count'] === 0 && !$r['loy']['ready'] && $r['loy']['paid'] === 5 && $r['loy']['svc'] === [0, 1] && $r['wl'] === []);
foreach (['2026-12-01', '2026-12-03', '2026-12-05', '2026-12-08'] as $d) past(1, $d);
past(1, '2026-12-09', 'Faqat soqol', 25000); // soqol sanalmaydi
$db->cancelBooking(past(1, '2026-12-10'), 'client'); // bekor qilingani sanalmaydi
call(1, ['action' => 'load']); check('4 ta kelgan: 4/5', $r['loy']['count'] === 4 && !$r['loy']['ready']);
$ns = past(1, '2026-12-11'); $db->setVisit($ns, true);
call(1, ['action' => 'load']); check('kelmagani sanalmaydi', $r['loy']['count'] === 4);
past(1, '2026-12-12', 'Soch va soqol', 50000);
call(1, ['action' => 'load']); check('5 ta: sovg\'a tayyor', $r['loy']['ready']);
call(1, $form); $gift = $db->booking($r['b'][0][0]);
check('6-si yarim narxda', $r['ok'] && $gift['discount'] === 1 && $gift['price'] === 15000 && $r['b'][0][8] === 1 && !$r['loy']['ready'] && $r['loy']['count'] === 0);
check('mijozga sovg\'a xabari', str_contains($tg->to(1)[0]['text'], "Sodiqlik sovg'asi") && str_contains($tg->to(1)[0]['text'], '15 000') && str_contains($tg->to(900)[0]['text'], '🎁'));
call(1, ["time" => "17:00"] + $form); $second = $db->booking($r['b'][1][0] ?? 0);
check('ikkinchi navbat to\'liq narx', $second !== null && $second['discount'] === 0 && $second['price'] === 30000);
call(1, ['action' => 'cancel', 'id' => $gift['id']]); call(1, ['action' => 'load']);
check('chegirmali bekor bo\'lsa huquq qaytadi', $r['loy']['ready']);
$soqol = $db->addBooking(['user_id' => 1, 'name' => 'J', 'phone' => '1', 'service' => 'Faqat soqol', 'price' => 25000, 'minutes' => 30, 'date' => '2026-12-23', 'time' => '10:00'], 0, '2026-12-21 09:00', ['services' => ['Soch olish'], 'paid' => 5, 'percent' => 50]);
check('boshqa xizmatga chegirma yo\'q', $db->booking($soqol)['discount'] === 0);
$db->cancelBooking($soqol, 'client');
$c2 = $c; $c2['loyalty'] = null; $bot = new BookingBot($tg, $db, new Schedule($c2, new DateTimeImmutable('2026-12-21 09:00')), $c2);
check('config: loyalty null o\'chiradi', call(1, ['action' => 'load'])['loy'] === null);
at('2026-12-21 09:00');
call(900, ['action' => 'load']); check('ustaga sodiqlik yo\'q', !isset($r['loy']) && !isset($r['wl']));
check('admin qo\'shganiga chegirma yo\'q', call(900, ['action' => 'book', 'svc' => 0, 'date' => '2026-12-23', 'time' => '18:00', 'name' => 'Usta', 'phone' => ''])['ok'] && $db->dayBookings('2026-12-23')[0]['discount'] === 0);

// ---------- Kelmadi belgisi ----------
at('2026-12-22 16:30');
$first = past(1, '2026-12-22', 'Soch olish', 30000, ['time' => '15:00']); // o'tgan, oldin 1 marta kelmagan
call(900, ['action' => 'load']); $row = array_values(array_filter($r['all'], fn($b) => $b['id'] === $first))[0] ?? null;
check('ustada bugungi o\'tgan navbat', $row !== null && $row['past'] && in_array('2026-12-20', array_column($r['all'], 'date'), true) && !in_array('2026-12-12', array_column($r['all'], 'date'), true));
check('ro\'yxatda narx va oldin kelmagan', $row['price'] === 30000 && $row['missed'] === 1 && !$row['noshow']);
call(1, ['action' => 'visit', 'id' => $first, 'noshow' => true]); check('mijoz belgilay olmaydi', !$r['ok'] && $db->booking($first)['visit'] === null);
call(900, ['action' => 'visit', 'id' => $second['id'], 'noshow' => true]); check('kelajakdagini belgilab bo\'lmaydi', !$r['ok']);
call(900, ['action' => 'visit', 'id' => 2, 'noshow' => true]); check('eski navbatni belgilab bo\'lmaydi', !$r['ok']);
call(900, ['action' => 'visit', 'id' => $first, 'noshow' => true]); $row = array_values(array_filter($r['all'], fn($b) => $b['id'] === $first))[0];
check('usta: kelmadi', $r['ok'] && $db->booking($first)['visit'] === 'noshow' && $row['noshow'] && $row['missed'] === 1);
call(900, ['action' => 'visit', 'id' => $first, 'noshow' => false]); check('usta: belgini olib tashlash', $r['ok'] && $db->booking($first)['visit'] === null);
call(900, ['action' => 'visit', 'id' => $first, 'noshow' => true]);
at('2026-12-22 16:40'); call(1, ["date" => "2026-12-26", "time" => "11:00"] + $form);
check('yangi navbatda ogohlantirish', $r['ok'] && str_contains($tg->to(900)[0]['text'] ?? '', '2 marta kelmagan'));

// ---------- Baho ----------
$tg->log = []; $tg->blocked = [];
at('2026-12-22 16:59'); $bot->tick(); check('xizmat tugaguncha so\'ralmaydi', asked(1) === 0);
$soch = past(3, '2026-12-22', 'Soch olish', 30000, ['time' => '14:00']);
at('2026-12-22 16:05'); $tg->log = []; $bot->tick(); check('1 soatdan keyin so\'raladi', count($tg->to(3)) === 1 && str_contains($tg->to(3)[0]['text'], 'Xizmat yoqdimi') && count($tg->to(3)[0]['reply_markup']['inline_keyboard'][0]) === 5);
check('kelmaganga so\'ralmaydi', asked(1) === 0);
$tg->log = []; $bot->tick(); check('ikkinchi marta so\'ralmaydi', $tg->to(3) === []);
$late = past(4, '2026-12-22', 'Soch olish', 30000, ['time' => '20:00']);
at('2026-12-22 23:00'); $tg->log = []; $bot->tick(); check('tunda so\'ralmaydi', $tg->to(4) === []);
at('2026-12-23 09:10'); $tg->log = []; $bot->tick(); check('ertalab so\'raladi', count($tg->to(4)) === 1);
$tg->offline = true; $x = past(6, '2026-12-23', 'Soch olish', 30000, ['time' => '10:00']); at('2026-12-23 13:00'); $tg->log = []; $bot->tick(); $tg->offline = false;
check('internet yo\'q: keyin qayta', $db->booking($x)['rate_asked'] === 0);
press(5, "rate:$soch:5"); check('birovnikini baholay olmaydi', $db->booking($soch)['rating'] === null);
press(3, "rate:$soch:9"); check('noto\'g\'ri baho', $db->booking($soch)['rating'] === null);
press(3, "rate:$soch:5"); check('5 yulduz', $db->booking($soch)['rating'] === 5 && str_contains($tg->edits()[0], '⭐⭐⭐⭐⭐') && str_contains($tg->to(900)[0]['text'], '5/5') && $db->getState(3)['step'] === null);
press(3, "rate:$soch:1"); check('qayta baholab bo\'lmaydi', $db->booking($soch)['rating'] === 5);
press(4, "rate:$late:2"); check('past baho: fikr so\'raladi', $db->getState(4)['step'] === 'rnote' && str_contains($tg->edits()[0], 'Nima yoqmadi'));
upd(4, ['text' => 'Navbatda <kutdim>']); check('fikr saqlandi va ustaga bordi', $db->booking($late)['rating_note'] === 'Navbatda <kutdim>' && str_contains($tg->to(900)[0]['text'], '&lt;kutdim&gt;') && $db->getState(4)['step'] === null);
press(4, 'rnoteskip'); check('yozmayman tugmasi', $db->getState(4)['step'] === null);

// ---------- Hisobot ----------
at('2026-12-23 13:00');
call(900, ['action' => 'load']); $w = $r['rep']['week']; $m = $r['rep']['month'];
check('hisobot: bu hafta', $w['title'] === 'Bu hafta' && $w['came'] === 4 && $w['noshow'] === 1 && $w['money'] === 120000 && $w['cancel'] === 2 && $w['ahead'] === 1);
check('hisobot: baho va fikr', $w['rating'] === [3.5, 2] && $w['notes'][0]['text'] === 'Navbatda <kutdim>');
check('hisobot: bu oy', $m['came'] === 11 && $m['top'][0] === ['Soch olish', 9] && $m['busy'] !== null && $r['rep']['prev']['came'] === 0);

// ---------- Hammaga xabar ----------
check('mijozlar soni', $r['aud'] === 5 && $r['out'] === 0);
call(1, ['action' => 'broadcast', 'text' => 'salom']); check('mijoz yubora olmaydi', !$r['ok'] && $db->outboxLeft() === 0);
call(900, ['action' => 'broadcast', 'text' => ' ']); check('bo\'sh xabar', !$r['ok']);
call(900, ['action' => 'broadcast', 'text' => str_repeat('a', 1001)]); check('uzun xabar', !$r['ok']);
call(900, ['action' => 'broadcast', 'text' => 'Bayramda <ishlamaymiz>']); check('navbatga qo\'yildi', $r['ok'] && $r['out'] === 5 && str_contains($r['info'], '5 ta'));
$tg->blocked = [4]; $tg->offline = true; $tg->log = []; $bot->tick(); check('internet yo\'q: qoladi', $db->outboxLeft() === 5);
$tg->offline = false; $tg->log = []; $bot->tick(); $got = $tg->to(3);
check('hammaga yetdi', $db->outboxLeft() === 0 && count($got) === 1 && str_contains($got[0]['text'], '&lt;ishlamaymiz&gt;') && !str_contains(json_encode($tg->to(900)), 'ishlamaymiz'));
$tg->blocked = [];

// ---------- Kutish ro'yxati ----------
at('2026-12-23 13:00');
call(7, ['action' => 'wait', 'date' => '2026-12-24', 'svc' => 0]); check('bo\'sh kunga kutish yo\'q', !$r['ok']);
$full = []; foreach ((new Schedule($c))->cells() as $t) { $id = $db->addBooking(['user_id' => 50, 'name' => 'B', 'phone' => '', 'service' => 'S', 'minutes' => 30, 'date' => '2026-12-24', 'time' => $t]); if ($id) $full[] = $id; }
call(7, ['action' => 'wait', 'date' => '2026-12-24', 'svc' => 0]); check('to\'la kunga kutish', $r['ok'] && $r['wl'] === ['2026-12-24']);
call(7, ['action' => 'wait', 'date' => '2026-12-27', 'svc' => 0]); check('yopiq kunga yo\'q', !$r['ok']);
$tg->log = []; $bot->tick(); check('joy chiqmasa xabar yo\'q', $tg->to(7) === []);
$db->cancelBooking($full[10], 'client'); $tg->log = []; $bot->tick();
check('30 daqiqa bo\'shadi, 1 soatlik sig\'maydi', $tg->to(7) === []);
$db->cancelBooking($full[11], 'client'); at('2026-12-23 23:00'); $tg->log = []; $bot->tick(); check('tunda kutadi', $tg->to(7) === []);
at('2026-12-24 08:30'); $tg->log = []; $bot->tick(); $got = $tg->to(7);
check('joy chiqdi: xabar', count($got) === 1 && str_contains($got[0]['text'], "bo'sh vaqt chiqdi") && isset($got[0]['reply_markup']['inline_keyboard'][0][0]['web_app']) && $db->waitingDates(7) === []);
$tg->log = []; $bot->tick(); check('bir marta yuboriladi', $tg->to(7) === []);
$db->waitFor(7, '2026-12-20', 60); $bot->tick(); check('eski kun o\'chadi', $db->waitlist() === []);
call(7, ['action' => 'unwait', 'date' => '2026-12-24']); check('kutishni bekor qilish', $r['ok']);

// ---------- Galereya ----------
$jpg = "\xFF\xD8\xFF\xE0" . str_repeat('x', 100);
$tg->photo = $jpg; upd(5, ['photo' => [['file_id' => 'a'], ['file_id' => 'b']]]); check('mijoz rasmi qo\'shilmaydi', $db->gallery() === []);
upd(900, ['photo' => [['file_id' => 'small'], ['file_id' => 'big']], 'caption' => 'Fade <b>']);
$g = $db->gallery(); $getFile = array_values(array_filter($tg->log, fn($l) => $l[0] === 'getFile'));
check('usta rasmi qo\'shildi', count($g) === 1 && $g[0]['caption'] === 'Fade <b>' && $getFile[0][1]['file_id'] === 'big' && file_get_contents("$tmp-gallery/{$g[0]['file']}") === $jpg && preg_match('/^[0-9a-f]{16}\.jpg$/', $g[0]['file']));
check('o\'chirish tugmasi', $tg->to(900)[0]['reply_markup']['inline_keyboard'][0][0]['callback_data'] === "adm_galdel:{$g[0]['id']}");
$tg->photo = '<?php echo 1;'; upd(901, ['photo' => [['file_id' => 'c']]]); check('rasm bo\'lmasa qo\'shilmaydi', count($db->gallery()) === 1 && str_contains($tg->to(901)[0]['text'], "yuklab bo'lmadi"));
$tg->photo = $jpg; upd(901, ['photo' => [['file_id' => 'd']]]);
call(5, ['action' => 'load']); check('mijoz galereyani ko\'radi', count($r['g']) === 2 && $r['g'][1][2] === 'Fade <b>');
call(5, ['action' => 'photodel', 'id' => $r['g'][0][0]]); check('mijoz o\'chira olmaydi', !$r['ok'] && count($db->gallery()) === 2);
$file = $db->gallery()[0]['file'];
call(900, ['action' => 'photodel', 'id' => $db->gallery()[0]['id']]); check('usta sahifadan o\'chiradi', $r['ok'] && count($r['g']) === 1 && !file_exists("$tmp-gallery/$file"));
call(900, ['action' => 'photodel', 'id' => 999]); check('yo\'q rasm', !$r['ok']);
press(900, "adm_galdel:{$db->gallery()[0]['id']}"); check('chatdan o\'chirish', $db->gallery() === [] && str_contains($tg->edits()[0], 'olib tashlandi'));
press(5, 'adm_galdel:1'); check('mijoz tugmasi ishlamaydi', str_contains(json_encode($tg->log), 'faqat usta'));

check('Telegram matnlari to\'g\'ri', $tg->bad === []);
foreach (glob("$tmp-gallery/*") ?: [] as $f) unlink($f);
@rmdir("$tmp-gallery");
echo $bad ? "$bad ta xato ($n tekshiruv)\n" : "HAMMASI OK: $n ta tekshiruv\n";
exit($bad ? 1 : 0);
