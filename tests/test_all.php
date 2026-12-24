<?php
// Butun botni soxta Telegram bilan sinaydi. Haqiqiy bazaga va tokenga tegmaydi.
[$_, $dir, $tmp] = $argv;
foreach (['Telegram', 'Database', 'Schedule', 'AdminPanel', 'Reminders', 'PageApi', 'Extras', 'InitData', 'BookingBot'] as $c) require "$dir/src/$c.php";
date_default_timezone_set('Asia/Tashkent');
error_reporting(E_ALL);
set_error_handler(function ($n, $m, $f, $l) { throw new ErrorException("$m ($f:$l)"); });

$config = require "$dir/config.example.php";
$config['admin_id'] = '900, 901';
$config['shop_phone'] = '+998 88 999 37 30';

class FakeTg extends Telegram
{
    public array $log = []; public array $blocked = []; public bool $offline = false; public array $bad = [];
    public function __construct() {}
    public function request(string $m, array $p = []): array
    {
        $this->log[] = [$m, $p];
        $text = $p['text'] ?? '';
        // Telegram cheklovlari
        if ($m !== 'answerCallbackQuery' && in_array($m, ['sendMessage', 'editMessageText'], true)) {
            if ($text === '') $this->bad[] = "bo'sh matn";
            if (mb_strlen(strip_tags($text)) > 4096) $this->bad[] = 'uzun matn';
            if (@simplexml_load_string('<r>' . $text . '</r>') === false) $this->bad[] = "buzuq HTML: $text";
            foreach ($p['reply_markup']['inline_keyboard'] ?? [] as $row) {
                if ($row === [] || count($row) > 8) $this->bad[] = 'tugma qatori';
                foreach ($row as $b) if (strlen($b['callback_data']) > 64) $this->bad[] = 'callback uzun: ' . $b['callback_data'];
            }
        }
        if ($m === 'answerCallbackQuery' && mb_strlen($text) > 200) $this->bad[] = "javob uzun: $text";
        if ($this->offline) return [];
        return in_array($p['chat_id'] ?? 0, $this->blocked, true) ? ['ok' => false, 'description' => 'blocked'] : ['ok' => true];
    }
}

$fail = 0; $n = 0;
function check(string $name, bool $ok): void { global $fail, $n; $n++; if (!$ok) { $fail++; echo "XATO  $name\n"; foreach ($GLOBALS['tg']->log as [$m, $p]) echo "      $m → " . ($p['chat_id'] ?? '') . ' ' . str_replace("\n", ' | ', $p['text'] ?? '') . "\n"; } }
function fresh(string $now): void { global $tmp, $tg, $db, $config, $bot; $db = null; $bot = null; gc_collect_cycles(); foreach (glob("$tmp*") as $f) @unlink($f); $db = new Database($tmp); $tg = new FakeTgKeep; at($now); }
class FakeTgKeep extends FakeTg { public static array $allBad = []; public function __destruct() { self::$allBad = array_merge(self::$allBad, $this->bad); } }
function at(string $now): void { global $tg, $db, $config, $bot, $sch; $sch = new Schedule($config, new DateTimeImmutable($now)); $bot = new BookingBot($tg, $db, $sch, $config); }
function say(int $u, string $text, array $x = []): void { global $tg, $bot; $tg->log = []; $bot->handleUpdate(['message' => $x + ['chat' => ['id' => $u, 'type' => 'private'], 'from' => ['id' => $u, 'first_name' => "T<$u>&", 'username' => "u$u"], 'text' => $text]]); }
function tap(int $u, string $data): void { global $tg, $bot; $tg->log = []; $bot->handleUpdate(['callback_query' => ['id' => 'c', 'data' => $data, 'from' => ['id' => $u, 'first_name' => 'T', 'username' => "u$u"], 'message' => ['chat' => ['id' => $u], 'message_id' => 5]]]); }
function win(int $u, $d): void { say($u, '', ['web_app_data' => ['data' => is_string($d) ? $d : json_encode($d), 'button_text' => 'x']]); }
function out(?int $to = null): string { global $tg; $s = ''; foreach ($tg->log as [$m, $p]) if ($to === null || ($p['chat_id'] ?? null) === $to) $s .= ($p['text'] ?? '') . "\n"; return $s; }
function buttons(?int $to = null): array { global $tg; $r = []; foreach ($tg->log as [$m, $p]) if ($to === null || ($p['chat_id'] ?? null) === $to) foreach (array_merge($p['reply_markup']['inline_keyboard'] ?? [], $p['reply_markup']['keyboard'] ?? []) as $row) foreach ($row as $b) $r[($b['callback_data'] ?? '') === 'busy' ? $b['text'] : ($b['callback_data'] ?? $b['text'])] = $b['text']; return $r; }
function has(string $s, ?int $to = null): bool { return str_contains(out($to), $s); }
function add(array $x): int { global $db; return $db->addBooking($x + ['user_id' => 1, 'name' => 'Ali', 'phone' => '+998901112233', 'service' => 'Soch olish', 'price' => 30000, 'minutes' => 60]); }

$B = '✂️ Navbatga yozilish'; $MY = '📋 Mening navbatlarim';

// ---------- Jadval ----------
fresh('2026-12-21 09:00'); // dushanba
$c = $sch->cells();
check('kataklar', count($c) === 22 && $c[0] === '10:00' && $c[4] === '12:00' && $c[5] === '13:30' && end($c) === '21:30');
check('soch oxirgi: tushlikdan oldin 11:30', $sch->fits('11:30', 60) && !$sch->fits('12:00', 60) && $sch->fits('12:00', 30));
check('soch oxirgi: 21:00', $sch->fits('21:00', 60) && !$sch->fits('21:30', 60) && $sch->fits('21:30', 30));
check('sana nomlari', $sch->nearLabel('2026-12-21') === 'Bugun, 21-dekabr' && $sch->nearLabel('2026-12-22') === 'Ertaga, 22-dekabr' && $sch->nearLabel('2026-12-23') === 'Chorshanba, 23-dekabr');

// ---------- Yangi mijoz, oynasiz ----------
say(1, '/start'); check('salom, xavfsiz ism', has('Arslonbek Barbershop') && has('T&lt;1&gt;&amp;') && !isset(buttons()['📒 Barcha navbatlar']));
say(1, $B); check('xizmatlar', count(buttons()) === 5 && isset(buttons()['svc:4']));
tap(1, 'day:2026-12-23'); check('xizmatsiz kun: eskirgan', has('eskirgan'));
say(1, $B); tap(1, 'svc:0'); check('yakshanba chiqmaydi', !isset(buttons()['day:2026-12-27']) && isset(buttons()['day:2026-12-26']));
tap(1, 'day:2026-12-23'); check('12:00 soch uchun yo\'q', !in_array('🟢 12:00', buttons(), true) && in_array('🟢 11:30', buttons(), true));
tap(1, 'time:2026-12-23 11:00'); check('ism so\'raldi', has('Ismingizni yozing'));
say(1, '7'); check('yomon ism', has('harflar bilan'));
say(1, "Ali <b>\nVali"); check('telefon so\'raldi', has('Telefon raqam'));
say(1, '12345'); check('yomon raqam', has("to'liq emas"));
say(1, '', ['contact' => ['phone_number' => '998901112233']]); check('izoh so\'raldi', has('Ustaga aytadigan'));
say(1, str_repeat('a', 301)); check('uzun izoh', has("uzun bo'lib"));
say(1, 'yon <i>kalta'); check('tasdiq', has("to'g'rimi") && has('+998901112233') && has('11:00–12:00'));
tap(1, 'editme'); say(1, 'Alisher'); say(1, '90 111 22 44'); check('ism tuzatildi, izoh saqlandi', has('Alisher') && has('+998901112244') && has('yon &lt;i&gt;kalta'));
tap(1, 'confirm'); check('band qilindi', has('band qilindi', 1)); check('ikkala ustaga xabar', has('Yangi navbat', 900) && has('Yangi navbat', 901) && has('Alisher', 900));
tap(1, 'confirm'); check('ikki marta bosish', has('eskirgan') && count($db->dayBookings('2026-12-23')) === 1);

// ---------- Tanish mijoz ----------
say(1, $B); tap(1, 'svc:2'); tap(1, 'day:2026-12-23');
check('bola: 11:00, 11:30 band; 10:30, 12:00 bo\'sh', in_array('🔴 11:00', buttons(), true) && in_array('🔴 11:30', buttons(), true) && in_array('🟢 10:30', buttons(), true) && in_array('🟢 12:00', buttons(), true));
tap(1, 'time:2026-12-23 11:30'); check('band vaqt rad', has("bo'sh emas"));
tap(1, 'time:2026-12-23 12:00'); check('ism qayta so\'ralmadi', has('Ustaga aytadigan'));
say(1, '➡️ Izohsiz davom etish'); tap(1, 'confirm'); check('2-navbat', count($db->upcoming(1, '2026-12-21 09:00')) === 2);
say(1, $B); check('limit', has('2 ta navbat bor'));
say(1, '📝 Oynasiz yozilish'); check('limit oynasiz', has('2 ta navbat bor'));

// 1 soatlik navbat 30 daqiqa ustiga tushmasin
say(2, $B); tap(2, 'svc:0'); tap(2, 'day:2026-12-23'); check('10:30 soch band (11:00 band)', in_array('🔴 10:30', buttons(), true) && in_array('🟢 10:00', buttons(), true));

// Bir vaqtga ikki kishi
fresh('2026-12-21 09:00');
foreach ([1, 2] as $u) { $db->saveClient($u, "Mijoz$u", '+99890111223' . $u); say($u, $B); tap($u, 'svc:0'); tap($u, 'day:2026-12-22'); tap($u, 'time:2026-12-22 15:00'); say($u, '➡️ Izohsiz davom etish'); }
tap(1, 'confirm'); tap(2, 'confirm'); check('ikkinchisi rad', has("band bo'lib qoldi", 2) && count($db->dayBookings('2026-12-22')) === 1);
tap(2, 'day:2026-12-22'); tap(2, 'time:2026-12-22 16:00'); say(2, '➡️ Izohsiz davom etish'); tap(2, 'confirm'); check('boshqa vaqt oldi', count($db->dayBookings('2026-12-22')) === 2);

// ---------- Vaqtni o'zgartirish ----------
fresh('2026-12-21 12:00'); $db->saveClient(1, 'Ali', '+998901112233');
$id = add(['date' => '2026-12-23', 'time' => '15:00']);
say(1, $MY); check('navbat kartasi', has('Chorshanba, 23-dekabr, 15:00–16:00') && has('yana 2 marta') && isset(buttons()["mv:$id"]));
say(2, $MY); check('birovniki ko\'rinmaydi', has("navbatingiz yo'q"));
foreach (['mv', 'del', 'delyes', 'ok', 'my', 'keep'] as $a) { tap(2, "$a:$id"); check("birovniki: $a", has('eskirgan') && $db->booking($id)['status'] === 'active'); }
tap(1, "mv:$id"); tap(1, 'day:2026-12-23'); check('o\'z vaqti ustiga: 14:30 bo\'sh', in_array('🟢 14:30', buttons(), true));
tap(1, 'time:2026-12-23 15:00'); check('hozirgi vaqtning o\'zi', has('hozirgi vaqti'));
tap(1, 'time:2026-12-23 15:30'); check('tasdiq so\'raldi', has('Eski: Chorshanba') && has('yana 1 marta')); check('hali o\'zgarmadi', $db->booking($id)['time'] === '15:00');
tap(1, 'mvok'); check('o\'zgardi', $db->booking($id)['time'] === '15:30' && (int) $db->booking($id)['changes'] === 1 && has("Mijoz vaqtini o'zgartirdi", 900) && has('15:00–16:00', 900) && has('15:30–16:30', 900));
tap(1, 'mvok'); check('ikki marta mvok', has('eskirgan') && (int) $db->booking($id)['changes'] === 1);
tap(1, "mv:$id"); tap(1, 'day:2026-12-24'); tap(1, 'time:2026-12-24 10:00'); check('oxirgi ogohlantirish', has("oxirgi o'zgartirish"));
$other = add(['user_id' => 3, 'date' => '2026-12-24', 'time' => '10:30', 'minutes' => 30]);
tap(1, 'mvok'); check('band bo\'lib qoldi: eskisi joyida', has('Eski navbat joyida') && $db->booking($id)['date'] === '2026-12-23' && (int) $db->booking($id)['changes'] === 1);
tap(1, 'day:2026-12-24'); tap(1, 'time:2026-12-24 14:00'); tap(1, 'mvok'); check('2-marta', (int) $db->booking($id)['changes'] === 2);
tap(1, "mv:$id"); check('3-marta: qolsin yoki bekor', has("boshqa o'zgartirib bo'lmaydi") && array_keys(buttons()) === ["keep:$id", "del:$id"]);
tap(1, "keep:$id"); check('qoldi', $db->booking($id)['status'] === 'active' && !isset(buttons()["mv:$id"]));
// o'sha kuni
$id2 = add(['date' => '2026-12-22', 'time' => '11:00']); at('2026-12-21 23:59'); tap(1, "mv:$id2"); check('bir kun oldin 23:59 mumkin', has('Kunni tanlang'));
tap(1, 'day:2026-12-25'); tap(1, 'time:2026-12-25 11:00'); at('2026-12-22 00:01'); tap(1, 'mvok'); check('yarim tundan keyin mumkin emas', has('Navbat bugun') && $db->booking($id2)['date'] === '2026-12-22');
say(1, $MY); check('bugungi kartada o\'zgartirish yo\'q', !isset(buttons()["mv:$id2"]) && isset(buttons()["del:$id2"]));

// ---------- Bekor qilish ----------
at('2026-12-22 07:59'); tap(1, "del:$id2"); check('3 soatdan ko\'p: oddiy', !has("qo'ng'iroq"));
at('2026-12-22 08:01'); tap(1, "del:$id2"); check('kam vaqt: qo\'ng\'iroq', has('2 soat 59 daqiqa qoldi') && has('+998 88 999 37 30') && $db->booking($id2)['status'] === 'active');
tap(1, "delyes:$id2"); check('bekor va ustaga xabar', $db->booking($id2)['status'] === 'cancelled' && has('Mijoz navbatni bekor qildi', 900) && has('qolgan edi', 900));
tap(1, "delyes:$id2"); check('qayta bekor: xabar takrorlanmaydi', !has('Mijoz navbatni', 900) && has('bekor qilingan', 1));
check('vaqt bo\'shadi', $db->isFree('2026-12-22', '11:00', 60));
at('2026-12-24 14:30'); tap(1, "del:$id"); check('o\'tgan navbat', has("o'tib ketgan"));

// ---------- Usta ----------
fresh('2026-12-21 12:00');
say(900, '/start'); check('usta menyusi', isset(buttons()['📒 Barcha navbatlar']) && isset(buttons()["➕ Mijoz qo'shish"]));
say(1, '📒 Barcha navbatlar'); check('mijoz ro\'yxatni ko\'rmaydi', has('menyudan tanlang'));
foreach (['adm_days', 'adm_close:2026-12-23', 'adm_closeall:2026-12-23', 'adm_bk:1', 'adm_delyes:1'] as $a) { tap(1, $a); check("mijozga taqiq $a", has('faqat usta') && $db->dayOverride('2026-12-23') === null); }
say(900, '📒 Barcha navbatlar'); check('bo\'sh ro\'yxat', has("navbat yo'q"));
$a = add(['user_id' => 1, 'date' => '2026-12-23', 'time' => '16:00', 'note' => 'x<y']); $b = add(['user_id' => 2, 'name' => 'Bobur', 'date' => '2026-12-21', 'time' => '18:00']); $c = add(['user_id' => 0, 'name' => 'Sardor', 'phone' => '', 'date' => '2026-12-23', 'time' => '10:00']); $e = add(['user_id' => 4, 'name' => 'Erkin', 'date' => '2026-12-21', 'time' => '10:00']);
say(900, '📒 Barcha navbatlar'); $o = out(); check('tartib', strpos($o, 'Erkin') < strpos($o, 'Bobur') && strpos($o, 'Bobur') < strpos($o, 'Sardor') && strpos($o, 'Sardor') < strpos($o, 'Ali') && has('✔️ <b>10:00') && has('4 ta'));
say(900, '☀️ Bugun'); check('bugun', has('2 ta mijoz') && has("jami 60 000 so'm") && !has('Sardor'));
say(900, '🌙 Ertaga'); check('ertaga', has("Navbat yo'q"));
tap(900, 'adm_slot:2026-12-22 15:00'); check('yopildi', in_array('🔒 15:00', buttons(), true) && !$db->isFree('2026-12-22', '14:30', 60));
tap(900, 'adm_slot:2026-12-22 15:00'); check('ochildi', $db->isFree('2026-12-22', '14:30', 60));
tap(900, 'adm_slot:2026-12-23 16:30'); check('mijoz ustidan yopilmaydi', has('mijoz yozilgan'));
tap(900, 'adm_slot:2026-12-22 12:30'); check('tushlik yopilmaydi', $db->blocks('2026-12-22') === []);
tap(900, 'adm_day:2026-12-23'); check('mijoz 2 katakda', buttons()["adm_bk:$a"] === '👤 16:30');
tap(900, 'adm_day:2027-01-30'); check('uzoq kun', has("ro'yxatda yo'q"));
tap(900, 'adm_day:2026-12-27'); check('yakshanba yopiq', isset(buttons()['adm_open:2026-12-27']));
tap(900, 'adm_open:2026-12-27'); say(1, $B); tap(1, 'svc:0'); check('yakshanba ochildi', isset(buttons()['day:2026-12-27']));
tap(900, 'adm_close:2026-12-27'); say(1, $B); tap(1, 'svc:0'); check('yakshanba yopildi', !isset(buttons()['day:2026-12-27']));
// kunni yopish
tap(900, 'adm_close:2026-12-23'); check('mijoz bor: so\'raydi', count(buttons()) === 3 && $db->dayOverride('2026-12-23') === null);
tap(900, 'adm_closekeep:2026-12-23'); check('mijozlar qoldi', count($db->dayBookings('2026-12-23')) === 2); say(3, $B); tap(3, 'svc:0'); check('yangisi yozila olmaydi', !isset(buttons()['day:2026-12-23']));
tap(1, "mv:$a"); check('yopiq kundan boshqa kunga ko\'chira oladi', isset(buttons()['day:2026-12-24']) && !isset(buttons()['day:2026-12-23']));
$tg->blocked = [1]; tap(900, 'adm_closeall:2026-12-23'); check('hammasi bekor, ro\'yxat', $db->dayBookings('2026-12-23') === [] && has("Qo'ng'iroq qilib chiqing", 900) && has('Xabar bormadi', 900) && has("Botda yo'q", 900) && has('navbatingiz bekor qilindi', 1)); $tg->blocked = [];
tap(900, 'adm_closeall:2026-12-21'); check('o\'tgan mijozga tegilmaydi', $db->booking($e)['status'] === 'active' && $db->booking($b)['status'] === 'cancelled');
// usta bekor qiladi va ko'chiradi
$x = add(['user_id' => 5, 'date' => '2026-12-24', 'time' => '10:00']);
tap(900, "adm_mv:$x"); tap(900, 'day:2026-12-25'); tap(900, 'time:2026-12-25 10:00'); tap(900, 'mvok'); check('usta ko\'chirdi', $db->booking($x)['date'] === '2026-12-25' && (int) $db->booking($x)['changes'] === 0 && has("Usta navbatingiz vaqtini o'zgartirdi", 5) && has('Mijozga xabar bordi', 900));
tap(900, "adm_del:$x"); tap(900, "adm_delyes:$x"); check('usta bekor qildi', $db->booking($x)['status'] === 'cancelled' && has('navbatingiz bekor qilindi', 5));
tap(900, "adm_delyes:$x"); check('qayta bekor: mijozga ikki marta bormaydi', !has('bekor', 5));
// mijoz qo'shish
say(900, "➕ Mijoz qo'shish"); tap(900, 'svc:1'); tap(900, 'day:2026-12-24'); tap(900, 'time:2026-12-24 19:00'); say(900, 'Nodir aka'); say(900, '➡️ Raqamsiz saqlash');
check('usta qo\'shdi', has("Mijoz qo'shildi") && $db->dayBookings('2026-12-24')[0]['name'] === 'Nodir aka' && (int) $db->dayBookings('2026-12-24')[0]['user_id'] === 0);
// uzun ro'yxat
foreach (['2026-12-22', '2026-12-24', '2026-12-25', '2026-12-26'] as $d) foreach ($sch->cells() as $t) $db->addBooking(['user_id' => 50, 'name' => str_repeat('Uzunism ', 4), 'phone' => '+998901112233', 'note' => str_repeat('izoh ', 50), 'service' => 'Bolalar uchun', 'price' => 25000, 'minutes' => 30, 'date' => $d, 'time' => $t]);
say(900, '📒 Barcha navbatlar'); check('uzun ro\'yxat bo\'lindi', count($tg->log) > 1); tap(900, 'adm_closeall:2026-12-22'); say(900, '🌙 Ertaga'); say(900, '🛠 Ish jadvali'); at('2026-12-23 12:00'); say(900, '🌙 Ertaga'); check('uzun kun bo\'lindi', count($tg->log) > 1);
say(1, $B); tap(1, 'svc:0');

// ---------- Eslatmalar ----------
fresh('2026-12-21 07:59'); $r = add(['date' => '2026-12-22', 'time' => '15:00']); $m = add(['user_id' => 0, 'date' => '2026-12-22', 'time' => '17:00']); add(['user_id' => 2, 'date' => '2026-12-21', 'time' => '20:00']);
$tick = function (string $t) { global $tg, $bot; at($t); $tg->log = []; $bot->tick(); };
$tick('2026-12-21 07:59'); check('07:59 jim', $tg->log === []);
$tg->offline = true; $tick('2026-12-21 08:00'); $tg->offline = false; $tick('2026-12-21 08:01'); check('internet qaytgach ro\'yxat', has('Bugungi ishlar', 900) && has('Bugungi ishlar', 901));
$tick('2026-12-21 08:02'); check('bir marta', $tg->log === []);
$tick('2026-12-21 17:59'); check('17:59 jim', $tg->log === []);
$tick('2026-12-21 18:00'); check('bir kun oldin', has('Ertaga navbatingiz bor', 1) && isset(buttons(1)["ok:$r"], buttons(1)["mv:$r"], buttons(1)["del:$r"]) && count($tg->log) === 1);
$tick('2026-12-21 18:01'); check('takror emas', $tg->log === []);
tap(1, "ok:$r"); check('kelaman', (int) $db->booking($r)['coming'] === 1); say(900, '🌙 Ertaga'); check('ustada 👍', has('👍'));
$tick('2026-12-21 19:00'); check('1 soat oldin', has('1 soat qoldi', 2) && count($tg->log) === 1);
$tick('2026-12-21 23:30'); check('tunda jim', $tg->log === []);
$tick('2026-12-22 14:05'); check('55 daqiqa', has('55 daqiqa qoldi', 1));
$tick('2026-12-27 09:00'); check('dam olish kuni jim', $tg->log === []);
// kechqurun ertaga uchun yozilgan: darhol "ertaga navbat" kelmasin
fresh('2026-12-21 19:30'); $db->saveClient(1, 'Ali', '+998901112233'); $db->setMeta('daily_list', '2026-12-21'); say(1, $B); tap(1, 'svc:0'); tap(1, 'day:2026-12-22'); tap(1, 'time:2026-12-22 10:00'); say(1, '➡️ Izohsiz davom etish'); tap(1, 'confirm'); $tick('2026-12-21 19:31'); check('yangi navbatga ortiqcha eslatma yo\'q', $tg->log === []);
$tick('2026-12-22 09:05'); check('ertasiga 1 soatlik eslatma', has('55 daqiqa', 1));

// ---------- Oyna ----------
fresh('2026-12-21 12:10'); $config['webapp_url'] = 'https://x.test/'; at('2026-12-21 12:10'); $db->saveClient(1, 'Ali', '+998901112233');
$id = add(['date' => '2026-12-23', 'time' => '15:00']); add(['user_id' => 9, 'name' => 'Maxfiy', 'phone' => '+998907777777', 'date' => '2026-12-23', 'time' => '17:00']);
say(1, $B); $kb = end($tg->log)[1]['reply_markup']['keyboard']; $url = $kb[0][0]['web_app']['url'];
parse_str(parse_url($url, PHP_URL_QUERY), $q); $json = base64_decode(strtr($q['d'], '-_', '+/')); $j = json_decode($json, true);
check('oyna ma\'lumoti', $j['b'] === [[$id, '2026-12-23', '15:00', 'Soch olish', 60, 2, 0, 0, 0]] && $j['d']['2026-12-23'] === '1111111100110011111111');
check('maxfiylik', !str_contains($json, 'Maxfiy') && !str_contains($json, '777') && !str_contains($json, 'Ali') && !str_contains($json, '1112233'));
check('uzunlik ' . strlen($url), strlen($url) < 1800);
foreach (['{{{', '5', '[]', '"a"', ['svc' => 0], ['svc' => '0', 'date' => '2026-12-23', 'time' => '10:00'], ['svc' => 9, 'date' => '2026-12-23', 'time' => '10:00'], ['svc' => 0, 'date' => [], 'time' => 5], ['svc' => 0, 'date' => '2026-12-23', 'time' => 'abc'], ['svc' => 0, 'date' => '2026-12-23', 'time' => '10:07'], ['svc' => 0, 'date' => '2026-12-23', 'time' => '12:00'], ['svc' => 0, 'date' => '2026-12-23', 'time' => '16:30'], ['svc' => 0, 'date' => '2026-12-27', 'time' => '10:00'], ['svc' => 0, 'date' => '2026-12-21', 'time' => '10:00']] as $i => $d) { win(1, $d); check("oyna rad $i", has('Jadval yangilandi') && $db->getState(1)['step'] === null); }
foreach ([['move' => 999, 'date' => '2026-12-24', 'time' => '10:00'], ['cancel' => 'x'], ['cancel' => [1]], ['cancel' => 2]] as $i => $d) { win(1, $d); check("oyna birovniki $i", has('topilmadi') && count($db->bookingsFrom('2026-12-21')) === 2); }
win(1, ['move' => $id, 'date' => '2026-12-24', 'time' => '10:00']); check('oynadan o\'zgartirish so\'raldi', has("o'zgartirilsinmi")); tap(1, 'mvok'); check('oynadan o\'zgardi', $db->booking($id)['date'] === '2026-12-24');
win(1, ['move' => $id, 'date' => '2026-12-24', 'time' => '10:00']); check('o\'sha vaqt', has('hozirgi vaqti')); tap(1, 'time:2026-12-24 11:00'); check('tugmalar ishlaydi', has("o'zgartirilsinmi"));
win(1, ['cancel' => $id]); check('oynadan bekor so\'raldi', has('bekor qilinsinmi') && $db->booking($id)['status'] === 'active');
win(1, ['svc' => 2, 'date' => '2026-12-23', 'time' => '12:00']); check('oynadan yozilish', has('Ustaga aytadigan')); say(1, 'ok'); tap(1, 'confirm'); check('oynadan band qilindi', count($db->dayBookings('2026-12-23')) === 2);
// ---------- «Ochish» tugmasi: ochiq jadval va havola ----------
$pub = $bot->publicSchedule('test_bot'); $pj = json_decode($pub, true);
check('ochiq jadvalda maxfiy narsa yo\'q', !preg_match('/Maxfiy|Ali|777|1112233/', $pub) && !isset($pj['b']) && $pj['u'] === 'test_bot' && $pj['d']['2026-12-23'][4] === '0');
at('2026-12-21 18:40'); check('vaqt o\'tishi faylni o\'zgartirmaydi', $bot->publicSchedule('test_bot') === $pub);
at('2026-12-22 00:01'); check('yangi kunda o\'zgaradi', $bot->publicSchedule('test_bot') !== $pub); at('2026-12-21 12:10');
$db->saveClient(7, 'Yangi', '+998901110000');
say(7, '/start n-0-20261225-1400'); check('havola: vaqt olindi', has('Juma, 25-dekabr, 14:00–15:00') && has('Ustaga aytadigan')); say(7, '➡️ Izohsiz davom etish'); tap(7, 'confirm'); check('havola: band qilindi', count($db->upcoming(7, '2026-12-21 12:10')) === 1);
say(8, '/start n-0-20261225-1400'); check('havola: band vaqt', has("bo'sh emas"));
say(8, '/start n-9-20261225-1600'); check('havola: yo\'q xizmat', has("bo'sh emas"));
say(8, '/start n-0-20261225-1600'); check('havola: yangi odamdan ism so\'raladi', has('Ismingizni'));
say(7, '/start my'); check('havola: navbatlarim', has('Navbatlaringiz: 1 ta'));
foreach (['/start abc', "/start n-0-1' OR 1", '/start'] as $x) { say(8, $x); check("havola: $x", has('xush kelibsiz') && $db->getState(8)['step'] === null); }
file_put_contents($argv[3], $q['d']);
$config['webapp_url'] = '';

// ---------- Eski bazani ko'chirish ----------
$db = null; $bot = null; gc_collect_cycles(); foreach (glob("$tmp*") as $f) @unlink($f);
$p = new PDO("sqlite:$tmp"); $p->exec("CREATE TABLE bookings (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, name TEXT NOT NULL, username TEXT, phone TEXT NOT NULL, note TEXT, date TEXT NOT NULL, time TEXT NOT NULL, created_at TEXT NOT NULL, service TEXT, reminded INTEGER NOT NULL DEFAULT 0, UNIQUE(date,time))");
$p->exec("INSERT INTO bookings VALUES (7,1,'A',NULL,'+998901112233',NULL,'2026-12-24','10:00','2026-12-20',NULL,0),(8,0,'yopiq',NULL,'',NULL,'2026-12-24','14:00','2026-12-20',NULL,1)"); $p = null;
$db = new Database($tmp); check('ko\'chirildi', count($db->dayBookings('2026-12-24')) === 1 && (int) $db->booking(7)['minutes'] === 60 && !$db->isFree('2026-12-24', '14:30', 30) && $db->isFree('2026-12-24', '15:00', 30));
$db = null; $db = new Database($tmp); check('ikkinchi ochilishda buzilmaydi', count($db->dayBookings('2026-12-24')) === 1);
$tg = new FakeTgKeep; at('2026-12-21 09:00'); say(900, '📒 Barcha navbatlar'); say(1, $MY); check('eski navbat ko\'rinadi', has('10:00–11:00'));
// zaxira
$bd = $tmp . '_backup'; @mkdir($bd); for ($i = 1; $i <= 15; $i++) touch(sprintf('%s/bot-2026-12-%02d.sqlite', $bd, $i)); $bot->tick($bd); $f = glob("$bd/*"); check('zaxira 14 ta', count($f) === 14 && filesize("$bd/bot-2026-12-21.sqlite") > 0); array_map('unlink', $f); rmdir($bd);

// ---------- Chat va sahifa bir vaqtda (tekshirish va yozish bitta qulf ostida bo'lishi kerak) ----------
fresh('2026-12-21 12:00'); $db->saveClient(1, 'Ali', '+998901112233');
$id = add(['date' => '2026-12-23', 'time' => '15:00']);
$db->moveBooking($id, '2026-12-23', '16:00', true, false, false, 2);
tap(1, "mv:$id"); tap(1, 'day:2026-12-24'); tap(1, 'time:2026-12-24 15:00');
$db->moveBooking($id, '2026-12-23', '17:00', true, false, false, 2); // shu orada sahifadan 2-marta
tap(1, 'mvok'); check('poyga: 2 martadan oshmaydi', (int) $db->booking($id)['changes'] === 2 && $db->booking($id)['time'] === '17:00' && has('2 marta'));
check('qulf: mijoz 3-marta ko\'chira olmaydi', !$db->moveBooking($id, '2026-12-25', '10:00', true, false, false, 2) && $db->booking($id)['date'] === '2026-12-23');
check('qulf: usta ko\'chira oladi', $db->moveBooking($id, '2026-12-25', '10:00', false, false, false, 2) && (int) $db->booking($id)['changes'] === 2);
$y = add(['date' => '2026-12-24', 'time' => '11:00']); tap(1, "mv:$y"); tap(1, 'day:2026-12-25'); tap(1, 'time:2026-12-25 15:00'); $db->cancelBooking($y, 'client');
tap(1, 'mvok'); check('poyga: bekor qilingan ko\'chmaydi', $db->booking($y)['status'] === 'cancelled' && $db->booking($y)['date'] === '2026-12-24' && has('eskirgan'));
$z = add(['user_id' => 5, 'date' => '2026-12-24', 'time' => '16:00']); tap(900, "adm_del:$z"); $db->cancelBooking($z, 'client');
tap(900, "adm_delyes:$z"); check('poyga: mijoz o\'zi bekor qilgan, unga xabar bormaydi', !has('bekor', 5) && $db->booking($z)['cancelled_by'] === 'client');
$w = add(['user_id' => 6, 'date' => '2026-12-26', 'time' => '10:00']); $db->cancelBooking($w, 'client');
tap(900, 'adm_closeall:2026-12-26'); check('kun yopildi: o\'zi bekor qilganga xabar bormaydi', !has('bekor', 6) && $db->booking($w)['cancelled_by'] === 'client');

$tg = null; $bot = null; $GLOBALS['tg'] = new FakeTg; gc_collect_cycles();
foreach (array_unique(FakeTgKeep::$allBad) as $x) { $fail++; echo "TELEGRAM XATO: $x\n"; }
echo $fail ? "$fail ta xato ($n tekshiruv)\n" : "HAMMASI OK: $n ta tekshiruv\n";
exit($fail ? 1 : 0);
