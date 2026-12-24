<?php
[$_, $dir, $tmp] = $argv;
foreach (['Telegram', 'Database', 'Schedule', 'AdminPanel', 'Reminders', 'PageApi', 'Extras', 'InitData', 'BookingBot'] as $c) require "$dir/src/$c.php";
date_default_timezone_set('Asia/Tashkent');
set_error_handler(function ($n, $m, $f, $l) { throw new ErrorException("$m ($f:$l)"); });
class Fake extends Telegram { public array $log = []; function __construct() {} function request(string $m, array $p = []): array { $this->log[] = [$p['chat_id'] ?? 0, $p['text'] ?? '']; return ['ok' => true]; } }
$c = require "$dir/config.example.php"; $c['admin_id'] = '900'; $c['shop_phone'] = '+998 88 999 37 30'; $c['webapp_url'] = 'https://x.test/p/'; $c['publish_schedule'] = true;
$n = 0; $bad = 0;
function check(string $t, bool $ok) { global $n, $bad, $r; $n++; if (!$ok) { $bad++; echo "XATO $t  " . json_encode($r['error'] ?? null, JSON_UNESCAPED_UNICODE) . "\n"; } }
function sign(array $f, string $token): string { ksort($f); $s = implode("\n", array_map(fn($k, $v) => "$k=$v", array_keys($f), $f)); $f['hash'] = hash_hmac('sha256', $s, hash_hmac('sha256', $token, 'WebAppData', true)); return http_build_query($f); }

// ---------- Imzo ----------
$now = 1_800_000_000; $T = '1:TEST'; $u = json_encode(['id' => 5, 'first_name' => "O'g'il & <b>", 'username' => 'x'], JSON_UNESCAPED_UNICODE);
$good = sign(['auth_date' => $now - 10, 'user' => $u, 'query_id' => 'AAA', 'signature' => 'zz'], $T);
check('to\'g\'ri imzo', InitData::user($good, $T, $now)['id'] === 5);
foreach ([
    'boshqa token' => sign(['auth_date' => $now, 'user' => $u], '2:BOSHQA'),
    'id almashtirilgan' => str_replace('%22id%22%3A5', '%22id%22%3A900', $good),
    'eskirgan' => sign(['auth_date' => $now - 90000, 'user' => $u], $T),
    'kelajakdan' => sign(['auth_date' => $now + 9000, 'user' => $u], $T),
    'imzosiz' => 'user=' . urlencode($u) . "&auth_date=$now", 'bo\'sh' => '', 'faqat hash' => 'hash=abc', 'massiv' => "hash[]=1&user=$u", 'massiv2' => 'hash=1&user[]=1',
    'foydalanuvchisiz' => sign(['auth_date' => $now], $T), 'id matn' => sign(['auth_date' => $now, 'user' => '{"id":"5"}'], $T),
] as $name => $d) check("rad: $name", InitData::user($d, $T, $now) === null);

// ---------- So'rovlar ----------
foreach (glob("$tmp*") as $f) unlink($f);
$db = new Database($tmp); $tg = new Fake;
function at(string $t) { global $bot, $tg, $db, $c; $bot = new BookingBot($tg, $db, new Schedule($c, new DateTimeImmutable($t)), $c); }
function call(int $id, array $in) { global $bot, $tg, $r; $tg->log = []; return $r = $bot->page(['id' => $id, 'username' => "u$id"], $in); }
function sent(int $id): string { global $tg; return implode("\n", array_column(array_filter($tg->log, fn($l) => $l[0] === $id), 1)); }
at('2026-12-21 12:00');
$form = ['action' => 'book', 'svc' => 0, 'date' => '2026-12-23', 'time' => '15:00', 'name' => 'Jasur', 'phone' => '90 123 45 67', 'note' => 'kalta <b>'];
call(1, ['action' => 'load']); check('yangi mijoz', $r['ok'] && $r['b'] === [] && $r['me'] === null && !$r['admin'] && !isset($r['all']));
foreach ([['name' => '1'], ['phone' => '123'], ['phone' => ''], ['note' => str_repeat('a', 301)], ['svc' => 9], ['svc' => '0'], ['time' => '12:00'], ['date' => '2026-12-27'], ['date' => []], ['name' => []], ['time' => '10:07']] as $x) { call(1, $x + $form); check('forma rad ' . json_encode($x), !$r['ok'] && $r['b'] === [] && $tg->log === []); }
call(1, $form); $id = $r['b'][0][0] ?? 0; check('band qilindi', $r['ok'] && count($r['b']) === 1 && $r['me']['phone'] === '+998901234567' && str_contains(sent(1), 'band qilindi') && str_contains(sent(900), 'Yangi navbat') && str_contains(sent(900), 'kalta &lt;b&gt;'));
check('vaqt band ko\'rinadi', $r['d']->{'2026-12-23'}[8] === '0' && $r['d']->{'2026-12-21'}[0] === '-');
call(2, $form); check('ikkinchi odam ololmaydi', !$r['ok'] && $r['b'] === []);
$leak = json_encode(call(2, ['action' => 'load'])); check('begona ma\'lumot chiqmaydi', !str_contains($leak, 'Jasur') && !str_contains($leak, '1234567') && !isset($r['all']));
call(2, ['action' => 'cancel', 'id' => $id]); check('birovnikini bekor qilolmaydi', !$r['ok'] && $db->booking($id)['status'] === 'active' && $tg->log === []);
call(2, ['action' => 'move', 'id' => $id, 'date' => '2026-12-24', 'time' => '10:00']); check('birovnikini ko\'chirolmaydi', !$r['ok'] && $db->booking($id)['date'] === '2026-12-23');
foreach (['1', null, [1], 999, -1] as $x) { call(1, ['action' => 'cancel', 'id' => $x]); check('yomon id', !$r['ok']); }
call(1, ['action' => 'zzz']); check('noma\'lum amal', !$r['ok']); call(1, []); check('amalsiz', !$r['ok']);
call(1, ['time' => '18:00', 'svc' => 2] + $form); check('ikkinchi navbat', $r['ok']); call(1, ['time' => '20:00'] + $form); check('limit', !$r['ok'] && str_contains($r['error'], '2 ta'));
call(1, ['action' => 'move', 'id' => $id, 'date' => '2026-12-23', 'time' => '15:00']); check('o\'sha vaqt', !$r['ok']);
call(1, ['action' => 'move', 'id' => $id, 'date' => '2026-12-23', 'time' => '18:00']); check('band vaqtga ko\'chmaydi', !$r['ok']);
call(1, ['action' => 'move', 'id' => $id, 'date' => '2026-12-23', 'time' => '15:30']); check('1-o\'zgartirish', $r['ok'] && str_contains(sent(900), "o'zgartirdi") && str_contains(sent(900), '15:00–16:00') && str_contains(sent(1), '15:30'));
call(1, ['action' => 'move', 'id' => $id, 'date' => '2026-12-24', 'time' => '10:00']); check('2-o\'zgartirish', $r['ok'] && $r['b'][1][5] === 0);
call(1, ['action' => 'move', 'id' => $id, 'date' => '2026-12-24', 'time' => '11:00']); check('3-si mumkin emas', !$r['ok'] && $db->booking($id)['time'] === '10:00');
// usta
call(900, ['action' => 'load']); check('usta hammasini ko\'radi', $r['admin'] && count($r['all']) === 2 && $r['all'][0]['phone'] === '+998901234567' && $r['all'][0]['time'] === '18:00' && $r['b'] === []);
call(900, ['name' => 'Sardor', 'phone' => '', 'time' => '10:00', 'note' => ''] + $form); check('usta mijoz qo\'shdi', $r['ok'] && count($r['all']) === 3 && $r['all'][0]['name'] === 'Sardor' && $db->client(900) === null);
// ---------- Usta amallari ----------
foreach (['slot' => ['time' => '19:00', 'closed' => true], 'open' => [], 'close' => [], 'closeall' => []] as $a => $x) { call(1, ['action' => $a, 'date' => '2026-12-26'] + $x); check("mijozga taqiq: $a", !$r['ok'] && $db->dayOverride('2026-12-26') === null && $db->blocks('2026-12-26') === [] && !isset($r['w'])); }
call(900, ['action' => 'slot', 'date' => '2026-12-26', 'time' => '19:00', 'closed' => true]); check('vaqt yopildi', $r['ok'] && substr($r['w']['2026-12-26']['cells'], 16, 1) === 'x');
call(900, ['action' => 'slot', 'date' => '2026-12-26', 'time' => '19:00', 'closed' => true]); check('takror: yopiqligicha', $r['ok'] && !$db->isFree('2026-12-26', '19:00', 30));
call(900, ['action' => 'slot', 'date' => '2026-12-26', 'time' => '19:00', 'closed' => false]); check('ochildi', $r['ok'] && $db->isFree('2026-12-26', '19:00', 30));
call(900, ['action' => 'slot', 'date' => '2026-12-24', 'time' => '10:30', 'closed' => true]); check('mijoz ustidan yopilmaydi', !$r['ok']);
foreach (['12:30', '25:00', '', []] as $t) { call(900, ['action' => 'slot', 'date' => '2026-12-26', 'time' => $t, 'closed' => true]); check('yomon vaqt', !$r['ok']); }
call(900, ['action' => 'slot', 'date' => '2026-12-21', 'time' => '10:00', 'closed' => true]); check('o\'tgan vaqt', !$r['ok']);
foreach (['2027-05-05', 'x', null] as $d) { call(900, ['action' => 'open', 'date' => $d]); check('yomon kun', !$r['ok']); }
call(900, ['action' => 'open', 'date' => '2026-12-27']); check('yakshanba ochildi', $r['w']['2026-12-27']['open'] && isset(((array) $r['d'])['2026-12-27'])); call(900, ['action' => 'close', 'date' => '2026-12-27']); check('yakshanba yopildi', !$r['w']['2026-12-27']['open']);
$y = $db->addBooking(['user_id' => 7, 'name' => 'Olim', 'phone' => '+998907770000', 'service' => 'Soch olish', 'price' => 1, 'minutes' => 60, 'date' => '2026-12-26', 'time' => '15:00']);
$z = $db->addBooking(['user_id' => 0, 'name' => 'Vali', 'phone' => '', 'service' => 'Soch olish', 'price' => 1, 'minutes' => 60, 'date' => '2026-12-26', 'time' => '17:00']);
call(900, ['action' => 'move', 'id' => $y, 'date' => '2026-12-26', 'time' => '17:30']); check('usta band vaqtga ko\'chirmaydi', !$r['ok']);
call(900, ['action' => 'move', 'id' => $y, 'date' => '2026-12-26', 'time' => '15:30']); check('usta ko\'chirdi', $r['ok'] && (int) $db->booking($y)['changes'] === 0 && str_contains(sent(7), "o'zgartirdi") && str_contains($r['info'], 'bordi'));
call(900, ['action' => 'close', 'date' => '2026-12-26']); check('yopildi, mijozlar qoldi', $r['ok'] && count($db->dayBookings('2026-12-26')) === 2 && $tg->log === []);
call(900, ['action' => 'closeall', 'date' => '2026-12-26']); check('hammasi bekor, ro\'yxat', $r['ok'] && count($r['calls']) === 2 && $r['calls'][0]['name'] === 'Olim' && str_contains($r['calls'][1]['sent'], "Botda yo'q") && str_contains(sent(7), 'bekor qilindi') && $db->dayBookings('2026-12-26') === []);
call(900, ['action' => 'load']); check('ro\'yxat takrorlanmaydi', !isset($r['calls']) && !isset($r['info'])); $db->setDay('2026-12-26', true);
$q = $db->addBooking(['user_id' => 7, 'name' => 'Olim', 'phone' => '1', 'service' => 'S', 'minutes' => 30, 'date' => '2026-12-22', 'time' => '15:00']);
call(1, ['action' => 'coming', 'id' => $q]); check('birov uchun kelaman', !$r['ok'] && !(int) $db->booking($q)['coming']);
call(7, ['action' => 'load']); check('kelaman so\'raladi', $r['b'][0][7] === 1); call(7, ['action' => 'coming', 'id' => $q]); check('kelaman', $r['ok'] && $r['b'][0][7] === 2);
call(900, ['action' => 'cancel', 'id' => $q]); check('usta bekor qildi', $r['ok'] && str_contains(sent(7), 'bekor qilindi') && $db->booking($q)['cancelled_by'] === 'admin'); call(900, ['action' => 'cancel', 'id' => $q]); check('takror bekor', !$r['ok'] && $tg->log === []);
$db->setDay('2026-12-25', false); call(1, ['action' => 'load']); check('yopiq kun chiqmaydi', !isset($r['d']->{'2026-12-25'}));
// o'sha kuni
at('2026-12-24 08:00'); call(1, ['action' => 'load']); check('kech bekor belgisi', $r['b'][0][6] === 1 && $r['b'][0][5] === 0);
call(1, ['action' => 'move', 'id' => $id, 'date' => '2026-12-26', 'time' => '11:00']); check('o\'sha kuni ko\'chirib bo\'lmaydi', !$r['ok']);
call(1, ['action' => 'cancel', 'id' => $id]); check('bekor qilindi', $r['ok'] && $r['b'] === [] && str_contains(sent(900), 'qolgan edi')); call(1, ['action' => 'cancel', 'id' => $id]); check('ikki marta bekor', !$r['ok'] && $tg->log === []);
// ---------- Bot chati: faqat «Ochish» ----------
class Btn extends Fake { public array $p = []; function request(string $m, array $p = []): array { $this->p[] = $p; return ['ok' => true]; } }
$tb = new Btn; $b2 = new BookingBot($tb, $db, new Schedule($c, new DateTimeImmutable('2026-12-24 12:00')), $c);
function chat(int $u, string $t) { global $tb, $b2; $tb->p = []; $b2->handleUpdate(['message' => ['chat' => ['id' => $u, 'type' => 'private'], 'from' => ['id' => $u, 'first_name' => 'A<b'], 'text' => $t]]); return $tb->p; }
foreach (['/start', '✂️ Navbatga yozilish', '📋 Mening navbatlarim', 'ℹ️ Manzil va narxlar', '⬅️ Bosh menyu'] as $t) { $p = chat(1, $t); check("chat: $t", count($p) === 2 && $p[0]['reply_markup'] === ['remove_keyboard' => true] && $p[1]['reply_markup']['inline_keyboard'][0][0]['web_app']['url'] === 'https://x.test/p/' && count($p[1]['reply_markup']['inline_keyboard']) === 1); }
$p = chat(1, 'salom'); check('chat: boshqa gap', count($p) === 1 && isset($p[0]['reply_markup']['inline_keyboard'])); $p = chat(1, '/panel'); check('panel mijozga yo\'q', !str_contains($p[0]['text'], 'Zaxira'));
$p = chat(900, '/panel'); check('panel ustaga', str_contains($p[0]['text'], 'Zaxira') && count($p[0]['reply_markup']['keyboard']) === 3); $p = chat(900, '/start'); check('panel yopildi', $p[0]['reply_markup'] === ['remove_keyboard' => true]);
$p = chat(7, '/start my'); check('sahifa ulanmasa: navbatlar chatda', str_contains($p[0]['text'], "navbatingiz yo'q"));
$db->saveClient(7, 'Olim', '+998907770000'); $p = chat(7, '/start n-0-20261226-1400'); check('sahifa ulanmasa: yozilish', str_contains(end($p)['text'], 'Ustaga aytadigan'));
// eslatmalar
$k = $db->addBooking(['user_id' => 7, 'name' => 'Olim', 'phone' => '1', 'service' => 'S', 'minutes' => 30, 'date' => '2026-12-25', 'time' => '15:00']); $db->setDay('2026-12-25', true); $db->setMeta('daily_list', '2026-12-24');
$tb->p = []; (new BookingBot($tb, $db, new Schedule($c, new DateTimeImmutable('2026-12-24 18:00')), $c))->tick(); $tb->p = array_values(array_filter($tb->p, fn($x) => $x['chat_id'] === 7)); $kb = $tb->p[0]['reply_markup']['inline_keyboard']; check('eslatma: kelaman va ochish', count($tb->p) === 1 && count($kb) === 2 && $kb[0][0]['callback_data'] === "ok:$k" && $kb[1][0]['web_app']['url'] === 'https://x.test/p/?tab=mine');
$tb->p = []; (new BookingBot($tb, $db, new Schedule($c, new DateTimeImmutable('2026-12-25 14:00')), $c))->tick(); $kb = array_values(array_filter($tb->p, fn($x) => $x['chat_id'] === 7)); check('1 soatlik eslatma', count($kb) === 1 && isset($kb[0]['reply_markup']['inline_keyboard'][0][0]['web_app']));
$pub = $b2->publicSchedule('b', 'https://t.test'); check('ochiq fayl toza', json_decode($pub, true)['a'] === 'https://t.test' && !preg_match('/Sardor|Jasur|1234567/', $pub));
echo $bad ? "$bad ta xato ($n)\n" : "HAMMASI OK: $n ta tekshiruv\n";
exit($bad ? 1 : 0);
