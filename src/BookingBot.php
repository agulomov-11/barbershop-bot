<?php

/**
 * Sartaroshxonaga navbatga yozilish boti — barcha mantiq shu yerda.
 *
 * Mijoz uchun bosqichlar:
 *   1. Kun tanlash      (inline tugmalar)
 *   2. Vaqt tanlash     (🟢 bo'sh / 🔴 band)
 *   3. Xizmat tanlash   (soch, soqol... narxi bilan) — config'da xizmatlar bo'lsa
 *   4. Telefon raqam    (tugma orqali, qo'lda yoki oldingi raqam)
 *   5. Izoh / xat       (ixtiyoriy)
 *   6. Tasdiqlash
 *
 * Admin (sartarosh) uchun:
 *   📒 Bugungi / 📅 Ertangi navbatlar ro'yxati
 *   🛠 Jadvalni boshqarish: vaqtni yopish/ochish, kunni yopish, navbatni bekor qilish
 */
class BookingBot
{
    // Mijoz menyusi
    private const BTN_BOOK   = '✂️ Navbatga yozilish';
    private const BTN_MY     = '📋 Mening navbatlarim';
    private const BTN_INFO   = 'ℹ️ Ma\'lumot';
    private const BTN_CANCEL = '❌ Bekor qilish';
    private const BTN_SKIP   = '➡️ Izohsiz davom etish';
    private const BTN_WINDOW  = '📅 Jadvalni ochish';
    private const BTN_CLASSIC = '📝 Oynasiz yozilish';

    // Admin menyusi
    private const BTN_ADM_TODAY    = '📒 Bugungi navbatlar';
    private const BTN_ADM_TOMORROW = '📅 Ertangi navbatlar';
    private const BTN_ADM_MANAGE   = '🛠 Jadvalni boshqarish';

    private const NOTE_MAX_LENGTH = 300;

    public function __construct(
        private Telegram $tg,
        private Database $db,
        private Schedule $schedule,
        private array $config,
    ) {
    }

    public function handleUpdate(array $update): void
    {
        if (isset($update['message'])) {
            $this->handleMessage($update['message']);
        } elseif (isset($update['callback_query'])) {
            $this->handleCallback($update['callback_query']);
        }
    }

    /**
     * Vaqti yaqinlashgan mijozlarga eslatma yuboradi.
     * bot.php har aylanishda (taxminan har 20 soniyada) chaqiradi.
     */
    public function sendReminders(): void
    {
        $minutes = $this->reminderMinutes();
        if ($minutes <= 0) {
            return;
        }

        $now   = $this->schedule->now();
        $until = $now->modify("+{$minutes} minutes");
        $due   = $this->db->dueReminders($now->format('Y-m-d H:i'), $until->format('Y-m-d H:i'));

        foreach ($due as $b) {
            $this->db->markReminded((int) $b['id']); // avval belgilaymiz — ikki marta yuborilmasin
            $when = $b['date'] === $now->format('Y-m-d') ? 'Bugun' : $this->schedule->label($b['date']);

            $this->tg->sendMessage(
                (int) $b['user_id'],
                "⏰ <b>Eslatma!</b>\n\n"
                . "{$when} soat <b>{$b['time']}</b> da sizni <b>{$this->e($this->config['shop_name'])}</b> da kutamiz 💈\n"
                . "📍 {$this->e($this->config['address'])}\n\n"
                . "Kela olmasangiz, iltimos navbatni bekor qiling: «" . self::BTN_MY . "»"
            );
        }
    }

    // =====================================================================
    //  Oddiy xabarlar (matn, kontakt)
    // =====================================================================

    private function handleMessage(array $message): void
    {
        // Faqat shaxsiy chatda ishlaymiz
        if (($message['chat']['type'] ?? '') !== 'private') {
            return;
        }

        $chatId = $message['chat']['id'];
        $userId = $message['from']['id'];
        $text   = trim($message['text'] ?? '');
        $state  = $this->db->getState($userId);

        // --- Har qanday bosqichda ishlaydigan buyruqlar ---
        if ($text === '/start' || $text === self::BTN_CANCEL) {
            $this->db->clearState($userId);
            if ($text === '/start') {
                $greeting = "Assalomu alaykum, <b>" . $this->e($message['from']['first_name'] ?? '') . "</b>! 💈\n"
                    . "<b>{$this->e($this->config['shop_name'])}</b> botiga xush kelibsiz.\n\n"
                    . "Navbatga yozilish uchun pastdagi tugmani bosing.";
                if ($this->isAdmin($userId)) {
                    $greeting .= "\n\n🔑 Siz adminsiz — pastda qo'shimcha tugmalar bor.";
                }
            } else {
                $greeting = "Bekor qilindi.";
            }
            $this->tg->sendMessage($chatId, $greeting, $this->mainMenu($userId));
            return;
        }

        if ($text === '/myid') {
            $this->tg->sendMessage($chatId, "Sizning ID: <code>{$userId}</code>");
            return;
        }

        // --- Admin tugmalari ---
        if ($this->isAdmin($userId)) {
            switch ($text) {
                case self::BTN_ADM_TODAY:
                case '/bugun':
                    $this->db->clearState($userId);
                    $this->sendAdminList($chatId, 'today');
                    return;

                case self::BTN_ADM_TOMORROW:
                case '/ertaga':
                    $this->db->clearState($userId);
                    $this->sendAdminList($chatId, 'tomorrow');
                    return;

                case self::BTN_ADM_MANAGE:
                    $this->db->clearState($userId);
                    [$msg, $kb] = $this->adminDaysView();
                    $this->tg->sendMessage($chatId, $msg, $kb);
                    return;
            }
        }

        // --- Bron oynasidan (Mini App) kelgan tanlov ---
        if (isset($message['web_app_data'])) {
            $this->receiveWindowChoice($chatId, $userId, (string) ($message['web_app_data']['data'] ?? ''));
            return;
        }

        // --- Foydalanuvchi biror bosqichda turgan bo'lsa ---
        if ($state['step'] === 'phone') {
            $this->receivePhone($message, $state['data']);
            return;
        }
        if ($state['step'] === 'note') {
            $this->receiveNote($chatId, $userId, $text, $state['data']);
            return;
        }

        // --- Asosiy menyu ---
        switch ($text) {
            case self::BTN_BOOK:
                $this->db->clearState($userId);
                if ($this->windowUrl() !== null) {
                    $this->sendWindowButton($chatId, "Pastdagi «" . self::BTN_WINDOW . "» tugmasini bosing va qulay vaqtni tanlang 👇");
                    break;
                }
                [$msg, $kb] = $this->daysView();
                $this->tg->sendMessage($chatId, $msg, $kb);
                break;

            case self::BTN_CLASSIC:
                $this->db->clearState($userId);
                [$msg, $kb] = $this->daysView();
                $this->tg->sendMessage($chatId, $msg, $kb);
                break;

            case self::BTN_MY:
                [$msg, $kb] = $this->myBookingsView($userId);
                $this->tg->sendMessage($chatId, $msg, $kb);
                break;

            case self::BTN_INFO:
                $this->tg->sendMessage($chatId, $this->infoText());
                $loc = $this->config['location'] ?? null;
                if (!empty($loc['lat']) && !empty($loc['lng'])) {
                    $this->tg->sendLocation($chatId, (float) $loc['lat'], (float) $loc['lng']);
                }
                break;

            default:
                $this->tg->sendMessage($chatId, "Iltimos, menyudan tanlang 👇", $this->mainMenu($userId));
        }
    }

    // =====================================================================
    //  Bron oynasi (Telegram Mini App, docs/index.html)
    // =====================================================================

    /**
     * Oyna manzili. Jadval "d" parametrida beriladi: faqat bo'sh/band belgisi,
     * mijozlarning ismi yoki telefoni hech qachon qo'shilmaydi.
     */
    private function windowUrl(): ?string
    {
        $base = $this->config['webapp_url'] ?? '';
        if ($base === '') {
            return null; // oyna yoqilmagan, eski tugmali usul ishlaydi
        }

        $slots = $this->schedule->slots();
        $days  = [];
        foreach (array_keys($this->schedule->availableDays()) as $date) {
            $booked = $this->db->bookedTimes($date);
            $mask   = '';
            foreach ($slots as $time) {
                $mask .= $this->schedule->isPast($date, $time) ? '-' : (in_array($time, $booked, true) ? '0' : '1');
            }
            $days[$date] = $mask;
        }

        $json = json_encode([
            'n' => $this->config['shop_name'],
            'h' => "{$this->config['work_start']}–{$this->config['work_end']}",
            'm' => $this->config['slot_minutes'],
            's' => array_map(fn($s) => [$s['name'], $s['price']], $this->services()),
            't' => $slots,
            'd' => (object) $days,
        ], JSON_UNESCAPED_UNICODE);

        return $base . '?d=' . rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    /** Tugma har safar yangidan yuboriladi, shunda ichidagi jadval yangi bo'ladi */
    private function sendWindowButton(int $chatId, string $text): void
    {
        $this->tg->sendMessage($chatId, $text, [
            'keyboard' => [
                [['text' => self::BTN_WINDOW, 'web_app' => ['url' => $this->windowUrl()]]],
                [['text' => self::BTN_CLASSIC], ['text' => self::BTN_CANCEL]],
            ],
            'resize_keyboard' => true,
        ]);
    }

    /** Oynadan kelgan ma'lumotga ishonmaymiz: hammasini qayta tekshiramiz */
    private function receiveWindowChoice(int $chatId, int $userId, string $json): void
    {
        $choice = json_decode($json, true);
        $date   = is_string($choice['date'] ?? null) ? $choice['date'] : '';
        $time   = is_string($choice['time'] ?? null) ? $choice['time'] : '';
        $this->db->clearState($userId);

        $problem = null;
        if (!$this->schedule->isBookable($date, $time)) {
            $problem = "Bu vaqt o'tib ketgan yoki mavjud emas.";
        } elseif (in_array($time, $this->db->bookedTimes($date), true)) {
            $problem = "Afsus, bu vaqt hozirgina band bo'ldi.";
        }

        $data     = ['date' => $date, 'time' => $time];
        $services = $this->services();
        if ($problem === null && $services !== []) {
            $index   = is_int($choice['svc'] ?? null) ? $choice['svc'] : -1;
            $service = $services[$index] ?? null;
            if ($service === null) {
                $problem = "Xizmat topilmadi.";
            } else {
                $data['service'] = "{$service['name']} — " . $this->price($service['price']);
            }
        }

        if ($problem !== null) {
            if ($this->windowUrl() !== null) {
                $this->sendWindowButton($chatId, "{$problem} Jadval yangilandi, qaytadan tanlang 👇");
            } else {
                $this->tg->sendMessage($chatId, $problem, $this->mainMenu($userId));
            }
            return;
        }

        if (count($this->db->upcomingBookings($userId, $this->nowString())) >= $this->config['max_active_bookings']) {
            $this->tg->sendMessage(
                $chatId,
                "Sizda allaqachon {$this->config['max_active_bookings']} ta faol navbat bor. Avval birini bekor qiling: «" . self::BTN_MY . "»",
                $this->mainMenu($userId)
            );
            return;
        }

        $this->askPhone($chatId, null, $userId, $data);
    }

    /** Telefon raqamni qabul qilish */
    private function receivePhone(array $message, array $data): void
    {
        $chatId = $message['chat']['id'];
        $userId = $message['from']['id'];

        $raw   = $message['contact']['phone_number'] ?? ($message['text'] ?? '');
        $phone = $this->normalizePhone($raw);

        if ($phone === null) {
            $this->tg->sendMessage(
                $chatId,
                "❗ Raqam noto'g'ri. Masalan: <code>+998901234567</code> yoki <code>901234567</code>\n"
                . "Yoki pastdagi «📱 Raqamni yuborish» tugmasini bosing.",
                $this->phoneKeyboard($userId)
            );
            return;
        }

        $data['phone'] = $phone;
        $this->db->setState($userId, 'note', $data);

        $this->tg->sendMessage(
            $chatId,
            "✍️ Sartaroshga izoh yoki xat qoldirishingiz mumkin.\n"
            . "Masalan: <i>«soqol ham olinadi»</i>, <i>«bolam uchun»</i>, <i>«10 daqiqa kechikishim mumkin»</i>.\n\n"
            . "Izoh kerak bo'lmasa — «" . self::BTN_SKIP . "» tugmasini bosing.",
            [
                'keyboard'        => [[['text' => self::BTN_SKIP]], [['text' => self::BTN_CANCEL]]],
                'resize_keyboard' => true,
            ]
        );
    }

    /** Izohni qabul qilish va tasdiqlashni so'rash */
    private function receiveNote(int $chatId, int $userId, string $text, array $data): void
    {
        if ($text === '') {
            $this->tg->sendMessage($chatId, "Izohni matn ko'rinishida yozing yoki «" . self::BTN_SKIP . "» ni bosing.");
            return;
        }
        if (mb_strlen($text) > self::NOTE_MAX_LENGTH) {
            $this->tg->sendMessage($chatId, "❗ Izoh juda uzun. Ko'pi bilan " . self::NOTE_MAX_LENGTH . " ta belgi.");
            return;
        }

        $data['note'] = $text === self::BTN_SKIP ? null : $text;
        $this->db->setState($userId, 'confirm', $data);

        // Reply klaviaturani olib tashlaymiz, keyin tasdiqlash xabarini yuboramiz
        $this->tg->sendMessage($chatId, "Deyarli tayyor! 👇", ['remove_keyboard' => true]);
        $this->tg->sendMessage(
            $chatId,
            "<b>Ma'lumotlarni tekshiring:</b>\n\n" . $this->bookingSummary($data),
            ['inline_keyboard' => [[
                ['text' => '✅ Tasdiqlash', 'callback_data' => 'confirm'],
                ['text' => '❌ Bekor qilish', 'callback_data' => 'abort'],
            ]]]
        );
    }

    // =====================================================================
    //  Inline tugmalar (callback) — mijoz
    // =====================================================================

    private function handleCallback(array $cb): void
    {
        $chatId    = $cb['message']['chat']['id'];
        $messageId = $cb['message']['message_id'];
        $userId    = $cb['from']['id'];
        [$action, $value] = array_pad(explode(':', $cb['data'] ?? '', 2), 2, '');

        if (str_starts_with($action, 'adm_')) {
            if (!$this->isAdmin($userId)) {
                $this->tg->answerCallback($cb['id'], "Ruxsat yo'q", true);
                return;
            }
            $this->handleAdminCallback($cb, $action, $value);
            return;
        }

        switch ($action) {
            case 'days': // ortga — kunlar ro'yxatiga
                $this->tg->answerCallback($cb['id']);
                [$msg, $kb] = $this->daysView();
                $this->tg->editMessage($chatId, $messageId, $msg, $kb);
                break;

            case 'day': // kun tanlandi
                if (!isset($this->schedule->availableDays()[$value])) {
                    $this->tg->answerCallback($cb['id'], "Bu kunga yozilib bo'lmaydi", true);
                    [$msg, $kb] = $this->daysView();
                    $this->tg->editMessage($chatId, $messageId, $msg, $kb);
                    return;
                }
                $this->tg->answerCallback($cb['id']);
                [$msg, $kb] = $this->timesView($value);
                $this->tg->editMessage($chatId, $messageId, $msg, $kb);
                break;

            case 'busy':
                $this->tg->answerCallback($cb['id'], "🔴 Bu vaqt band. Iltimos, 🟢 yashil vaqtlardan birini tanlang.", true);
                break;

            case 'time': // vaqt tanlandi
                $this->chooseTime($cb, $value);
                break;

            case 'svc': // xizmat tanlandi
                $this->chooseService($cb, (int) $value);
                break;

            case 'confirm':
                $this->confirmBooking($cb);
                break;

            case 'abort':
                $this->db->clearState($userId);
                $this->tg->answerCallback($cb['id']);
                $this->tg->editMessage($chatId, $messageId, "❌ Yozilish bekor qilindi.");
                $this->tg->sendMessage($chatId, "Bosh menyu 👇", $this->mainMenu($userId));
                break;

            case 'del': // o'z navbatini bekor qilish
                $this->cancelOwnBooking($cb, (int) $value);
                break;

            default:
                $this->tg->answerCallback($cb['id']);
        }
    }

    private function chooseTime(array $cb, string $value): void
    {
        $chatId    = $cb['message']['chat']['id'];
        $messageId = $cb['message']['message_id'];
        $userId    = $cb['from']['id'];
        [$date, $time] = array_pad(explode(' ', $value, 2), 2, '');

        if (!$this->schedule->isBookable($date, $time)) {
            $this->tg->answerCallback($cb['id'], "Bu vaqt o'tib ketgan yoki mavjud emas", true);
            [$msg, $kb] = $this->daysView();
            $this->tg->editMessage($chatId, $messageId, $msg, $kb);
            return;
        }
        if (in_array($time, $this->db->bookedTimes($date), true)) {
            $this->tg->answerCallback($cb['id'], "Afsus, bu vaqt hozirgina band bo'ldi", true);
            [$msg, $kb] = $this->timesView($date);
            $this->tg->editMessage($chatId, $messageId, $msg, $kb);
            return;
        }
        if (count($this->db->upcomingBookings($userId, $this->nowString())) >= $this->config['max_active_bookings']) {
            $this->tg->answerCallback(
                $cb['id'],
                "Sizda allaqachon {$this->config['max_active_bookings']} ta faol navbat bor. Avval birini bekor qiling.",
                true
            );
            return;
        }

        $this->tg->answerCallback($cb['id']);
        $data     = ['date' => $date, 'time' => $time];
        $services = $this->services();

        if ($services === []) {
            $this->askPhone($chatId, $messageId, $userId, $data);
            return;
        }

        // Xizmat tanlash
        $this->db->setState($userId, 'service', $data);
        $rows = [];
        foreach ($services as $i => $s) {
            $rows[] = [['text' => "{$s['name']} — " . $this->price($s['price']), 'callback_data' => "svc:{$i}"]];
        }
        $rows[] = [['text' => '⬅️ Boshqa vaqt', 'callback_data' => "day:{$date}"]];

        $this->tg->editMessage(
            $chatId,
            $messageId,
            "✅ Tanlandi: <b>{$this->schedule->label($date)}, {$time}</b>\n\n✂️ <b>Xizmat turini tanlang:</b>",
            ['inline_keyboard' => $rows]
        );
    }

    private function chooseService(array $cb, int $index): void
    {
        $chatId    = $cb['message']['chat']['id'];
        $messageId = $cb['message']['message_id'];
        $userId    = $cb['from']['id'];
        $state     = $this->db->getState($userId);
        $service   = $this->services()[$index] ?? null;

        if ($state['step'] !== 'service' || $service === null) {
            $this->tg->answerCallback($cb['id'], "Bu so'rov eskirgan. Qaytadan boshlang.", true);
            [$msg, $kb] = $this->daysView();
            $this->tg->editMessage($chatId, $messageId, $msg, $kb);
            return;
        }

        $this->tg->answerCallback($cb['id']);
        $data = $state['data'];
        $data['service'] = "{$service['name']} — " . $this->price($service['price']);
        $this->askPhone($chatId, $messageId, $userId, $data);
    }

    private function askPhone(int $chatId, ?int $messageId, int $userId, array $data): void
    {
        $this->db->setState($userId, 'phone', $data);

        $chosen = "✅ Tanlandi: <b>{$this->schedule->label($data['date'])}, {$data['time']}</b>";
        if (!empty($data['service'])) {
            $chosen .= "\n✂️ {$this->e($data['service'])}";
        }
        if ($messageId === null) {
            $this->tg->sendMessage($chatId, $chosen); // oynadan kelgan: o'zgartiradigan xabar yo'q
        } else {
            $this->tg->editMessage($chatId, $messageId, $chosen);
        }

        $text = "📱 Telefon raqamingizni yuboring — sartarosh kerak bo'lsa siz bilan bog'lanadi.\n\n"
            . "Pastdagi tugmani bosing yoki qo'lda yozing: <code>+998901234567</code>";
        if ($this->db->lastPhone($userId)) {
            $text .= "\n\nYoki oldingi raqamingizni tanlang 👇";
        }
        $this->tg->sendMessage($chatId, $text, $this->phoneKeyboard($userId));
    }

    private function confirmBooking(array $cb): void
    {
        $chatId    = $cb['message']['chat']['id'];
        $messageId = $cb['message']['message_id'];
        $from      = $cb['from'];
        $userId    = $from['id'];
        $state     = $this->db->getState($userId);

        if ($state['step'] !== 'confirm') {
            $this->tg->answerCallback($cb['id'], "Bu so'rov eskirgan. Qaytadan yoziling.", true);
            $this->tg->editMessage($chatId, $messageId, "⌛ So'rov eskirgan.");
            return;
        }

        $d = $state['data'];

        // Tasdiqlaguncha vaqt o'tib ketgan bo'lishi mumkin
        if (!$this->schedule->isBookable($d['date'], $d['time'])) {
            $this->db->clearState($userId);
            $this->tg->answerCallback($cb['id'], "Bu vaqt o'tib ketdi. Boshqa vaqt tanlang.", true);
            [$msg, $kb] = $this->daysView();
            $this->tg->editMessage($chatId, $messageId, $msg, $kb);
            return;
        }

        // Navbatgacha eslatma vaqtidan kam qolgan bo'lsa, eslatma kerak emas
        $start    = DateTimeImmutable::createFromFormat('!Y-m-d H:i', "{$d['date']} {$d['time']}");
        $reminded = $start->getTimestamp() - $this->schedule->now()->getTimestamp() <= $this->reminderMinutes() * 60;

        $name = trim(($from['first_name'] ?? '') . ' ' . ($from['last_name'] ?? ''));
        $id   = $this->db->addBooking(
            $userId, $name, $from['username'] ?? null, $d['phone'], $d['note'],
            $d['service'] ?? null, $d['date'], $d['time'], $reminded
        );

        if ($id === null) {
            // Shu orada boshqa kimdir shu vaqtni olib qo'ydi
            $this->db->clearState($userId);
            $this->tg->answerCallback($cb['id'], "Afsus, bu vaqt band bo'lib qoldi. Boshqa vaqt tanlang.", true);
            [$msg, $kb] = $this->timesView($d['date']);
            $this->tg->editMessage($chatId, $messageId, $msg, $kb);
            return;
        }

        $this->db->clearState($userId);
        $this->tg->answerCallback($cb['id'], "Navbat band qilindi!");

        $text = "🎉 <b>Siz navbatga yozildingiz!</b>\n\n" . $this->bookingSummary($d)
            . "\n\n📍 {$this->e($this->config['address'])}";
        if (!$reminded) {
            $text .= "\n⏰ Navbatdan {$this->reminderMinutes()} daqiqa oldin eslatma yuboraman.";
        }
        $text .= "\n\nBekor qilish: «" . self::BTN_MY . "»";

        $this->tg->editMessage($chatId, $messageId, $text);
        $this->tg->sendMessage($chatId, "Bosh menyu 👇", $this->mainMenu($userId));

        $this->notifyAdmin(
            "🆕 <b>Yangi navbat #{$id}</b>\n\n"
            . "👤 {$this->e($name)}" . (isset($from['username']) ? " (@{$from['username']})" : '') . "\n"
            . $this->bookingSummary($d)
        );
    }

    private function cancelOwnBooking(array $cb, int $bookingId): void
    {
        $chatId    = $cb['message']['chat']['id'];
        $messageId = $cb['message']['message_id'];
        $userId    = $cb['from']['id'];

        $booking = $this->db->cancelBooking($bookingId, $userId);

        if ($booking === null) {
            $this->tg->answerCallback($cb['id'], "Navbat topilmadi", true);
        } else {
            $this->tg->answerCallback($cb['id'], "Navbat bekor qilindi");
            $this->notifyAdmin(
                "❌ <b>Mijoz navbatni bekor qildi #{$booking['id']}</b>\n\n"
                . "👤 {$this->e($booking['name'])}, {$this->e($booking['phone'])}\n"
                . "🗓 {$this->schedule->label($booking['date'])}, {$booking['time']}"
            );
        }

        [$msg, $kb] = $this->myBookingsView($userId);
        $this->tg->editMessage($chatId, $messageId, $msg, $kb);
    }

    // =====================================================================
    //  Inline tugmalar — admin (sartarosh)
    // =====================================================================

    private function handleAdminCallback(array $cb, string $action, string $value): void
    {
        $chatId    = $cb['message']['chat']['id'];
        $messageId = $cb['message']['message_id'];
        $show = function (array $view) use ($chatId, $messageId) {
            [$msg, $kb] = $view;
            $this->tg->editMessage($chatId, $messageId, $msg, $kb);
        };

        switch ($action) {
            case 'adm_days':
                $this->tg->answerCallback($cb['id']);
                $show($this->adminDaysView());
                break;

            case 'adm_day':
                if (!isset($this->schedule->availableDays()[$value])) {
                    $this->tg->answerCallback($cb['id'], "Bu kun ro'yxatda yo'q (o'tib ketgan yoki dam olish kuni)", true);
                    $show($this->adminDaysView());
                    return;
                }
                $this->tg->answerCallback($cb['id']);
                $show($this->adminDayView($value));
                break;

            case 'adm_slot': // vaqtni bosish: yopish / ochish / mijozni ko'rish
                [$date, $time] = array_pad(explode(' ', $value, 2), 2, '');
                if (!$this->schedule->isBookable($date, $time)) {
                    $this->tg->answerCallback($cb['id'], "Bu vaqt o'tib ketgan", true);
                    $show($this->adminDaysView());
                    return;
                }

                $row = $this->db->slotsMap($date)[$time] ?? null;

                if ($row === null) {
                    $ok = $this->db->blockSlot($date, $time);
                    $this->tg->answerCallback($cb['id'], $ok ? "🔒 {$time} yopildi" : "Hozirgina mijoz yozildi", !$ok);
                    $show($this->adminDayView($date));
                } elseif ((int) $row['user_id'] === 0) {
                    $this->db->unblockSlot($date, $time);
                    $this->tg->answerCallback($cb['id'], "🔓 {$time} ochildi");
                    $show($this->adminDayView($date));
                } else {
                    $this->tg->answerCallback($cb['id']);
                    $show($this->bookingDetailView($row));
                }
                break;

            case 'adm_close': // butun kunni yopish
                foreach ($this->schedule->futureSlots($value) as $time) {
                    if (!in_array($time, $this->db->bookedTimes($value), true)) {
                        $this->db->blockSlot($value, $time);
                    }
                }
                $this->tg->answerCallback($cb['id'], "🔒 Kun yopildi (yozilgan mijozlar saqlanib qoldi)", true);
                $show($this->adminDayView($value));
                break;

            case 'adm_open': // kunni to'liq ochish
                $this->db->unblockDay($value);
                $this->tg->answerCallback($cb['id'], "🔓 Kun ochildi");
                $show($this->adminDayView($value));
                break;

            case 'adm_del': // mijoz navbatini bekor qilish — avval so'raymiz
                $b = $this->db->getBooking((int) $value);
                if ($b === null || (int) $b['user_id'] === 0) {
                    $this->tg->answerCallback($cb['id'], "Navbat topilmadi", true);
                    $show($this->adminDaysView());
                    return;
                }
                $this->tg->answerCallback($cb['id']);
                $this->tg->editMessage(
                    $chatId,
                    $messageId,
                    "❓ <b>{$this->e($b['name'])}</b> ning {$this->schedule->label($b['date'])}, {$b['time']} dagi navbati bekor qilinsinmi?\n\n"
                    . "Mijozga bu haqda xabar boradi.",
                    ['inline_keyboard' => [[
                        ['text' => '✅ Ha, bekor qilinsin', 'callback_data' => "adm_delyes:{$b['id']}"],
                        ['text' => '⬅️ Yo\'q', 'callback_data' => "adm_day:{$b['date']}"],
                    ]]]
                );
                break;

            case 'adm_delyes':
                $b = $this->db->getBooking((int) $value);
                if ($b === null || (int) $b['user_id'] === 0) {
                    $this->tg->answerCallback($cb['id'], "Navbat topilmadi", true);
                    $show($this->adminDaysView());
                    return;
                }
                $this->db->deleteBooking((int) $b['id']);
                $this->tg->sendMessage(
                    (int) $b['user_id'],
                    "😔 Kechirasiz, <b>{$this->schedule->label($b['date'])}, {$b['time']}</b> dagi navbatingiz sartarosh tomonidan bekor qilindi.\n\n"
                    . "Boshqa qulay vaqtga yozilishingiz mumkin: «" . self::BTN_BOOK . "»"
                );
                $this->tg->answerCallback($cb['id'], "Navbat bekor qilindi, mijozga xabar yuborildi", true);
                $show(isset($this->schedule->availableDays()[$b['date']]) ? $this->adminDayView($b['date']) : $this->adminDaysView());
                break;

            default:
                $this->tg->answerCallback($cb['id']);
        }
    }

    // =====================================================================
    //  Ko'rinishlar (xabar matni + tugmalar)
    // =====================================================================

    /** Mijoz uchun: kunlar ro'yxati */
    private function daysView(): array
    {
        $days = $this->schedule->availableDays();

        if ($days === []) {
            return ["😔 Yaqin kunlarda bo'sh kun yo'q.", null];
        }

        $buttons = [];
        foreach ($days as $date => $label) {
            $free = count(array_diff($this->schedule->futureSlots($date), $this->db->bookedTimes($date)));
            $buttons[] = ['text' => $free > 0 ? "{$label} ({$free})" : "{$label} — to'la", 'callback_data' => "day:{$date}"];
        }

        return [
            "🗓 <b>Kunni tanlang:</b>\n<i>Qavs ichida — bo'sh vaqtlar soni</i>",
            ['inline_keyboard' => array_chunk($buttons, 2)],
        ];
    }

    /** Mijoz uchun: bir kunning vaqtlari — 🟢 bo'sh, 🔴 band */
    private function timesView(string $date): array
    {
        $booked  = $this->db->bookedTimes($date);
        $buttons = [];

        foreach ($this->schedule->futureSlots($date) as $time) {
            $buttons[] = in_array($time, $booked, true)
                ? ['text' => "🔴 {$time}", 'callback_data' => 'busy']
                : ['text' => "🟢 {$time}", 'callback_data' => "time:{$date} {$time}"];
        }

        $rows   = array_chunk($buttons, 4);
        $rows[] = [['text' => '⬅️ Kunlarga qaytish', 'callback_data' => 'days']];

        return [
            "🗓 <b>{$this->schedule->label($date)}</b>\n\n"
            . "🟢 — bo'sh, 🔴 — band\nQulay vaqtni tanlang:",
            ['inline_keyboard' => $rows],
        ];
    }

    private function myBookingsView(int $userId): array
    {
        $bookings = $this->db->upcomingBookings($userId, $this->nowString());

        if ($bookings === []) {
            return ["Sizda hozircha navbat yo'q. «" . self::BTN_BOOK . "» tugmasini bosing.", null];
        }

        $text    = "📋 <b>Sizning navbatlaringiz:</b>\n";
        $buttons = [];
        foreach ($bookings as $b) {
            $text .= "\n🗓 {$this->schedule->label($b['date'])}, <b>{$b['time']}</b>";
            if ($b['service']) {
                $text .= "\n   ✂️ {$this->e($b['service'])}";
            }
            if ($b['note']) {
                $text .= "\n   ✍️ <i>{$this->e($b['note'])}</i>";
            }
            $buttons[] = [['text' => "❌ Bekor qilish: " . $this->schedule->label($b['date'], true) . " {$b['time']}", 'callback_data' => "del:{$b['id']}"]];
        }

        return [$text, ['inline_keyboard' => $buttons]];
    }

    /** Admin: kunlar ro'yxati, har kunda mijozlar va bo'sh vaqtlar soni */
    private function adminDaysView(): array
    {
        $days = $this->schedule->availableDays();
        if ($days === []) {
            return ["Yaqin kunlarda ish kuni yo'q.", null];
        }

        $buttons = [];
        foreach ($days as $date => $label) {
            $map     = $this->slotsMapFuture($date);
            $clients = count(array_filter($map, fn($r) => $r !== null && (int) $r['user_id'] > 0));
            $free    = count(array_filter($map, fn($r) => $r === null));
            $buttons[] = ['text' => "{$label} · 👤{$clients} · 🟢{$free}", 'callback_data' => "adm_day:{$date}"];
        }

        return [
            "🛠 <b>Jadvalni boshqarish</b>\n\nKunni tanlang:\n👤 — yozilgan mijozlar, 🟢 — bo'sh vaqtlar",
            ['inline_keyboard' => array_chunk($buttons, 2)],
        ];
    }

    /** Admin: bir kunning vaqtlari — bosib yopish/ochish yoki mijozni ko'rish */
    private function adminDayView(string $date): array
    {
        $map     = $this->slotsMapFuture($date);
        $buttons = [];
        $clients = '';

        foreach ($map as $time => $row) {
            if ($row === null) {
                $buttons[] = ['text' => "🟢 {$time}", 'callback_data' => "adm_slot:{$date} {$time}"];
            } elseif ((int) $row['user_id'] === 0) {
                $buttons[] = ['text' => "🔒 {$time}", 'callback_data' => "adm_slot:{$date} {$time}"];
            } else {
                $buttons[] = ['text' => "👤 {$time}", 'callback_data' => "adm_slot:{$date} {$time}"];
                $clients  .= "\n<b>{$time}</b> — {$this->e($row['name'])}, {$this->e($row['phone'])}";
            }
        }

        $rows   = array_chunk($buttons, 4);
        $rows[] = [
            ['text' => '🔒 Kunni yopish', 'callback_data' => "adm_close:{$date}"],
            ['text' => '🔓 Kunni ochish', 'callback_data' => "adm_open:{$date}"],
        ];
        $rows[] = [['text' => '⬅️ Kunlar', 'callback_data' => 'adm_days']];

        return [
            "🛠 <b>{$this->schedule->label($date)}</b>\n\n"
            . "🟢 bo'sh — bossangiz yopiladi\n"
            . "🔒 yopiq — bossangiz ochiladi\n"
            . "👤 mijoz — bossangiz ma'lumoti chiqadi\n"
            . ($clients !== '' ? "\n<b>Mijozlar:</b>{$clients}" : "\nHozircha mijoz yo'q."),
            ['inline_keyboard' => $rows],
        ];
    }

    /** Admin: bitta navbat haqida to'liq ma'lumot */
    private function bookingDetailView(array $b): array
    {
        $text = "👤 <b>{$this->e($b['name'])}</b>" . ($b['username'] ? " (@{$b['username']})" : '') . "\n"
            . "🗓 {$this->schedule->label($b['date'])}, <b>{$b['time']}</b>\n"
            . "📱 {$this->e($b['phone'])}\n"
            . ($b['service'] ? "✂️ {$this->e($b['service'])}\n" : '')
            . "✍️ " . ($b['note'] ? "<i>{$this->e($b['note'])}</i>" : '—') . "\n\n"
            . "<i>Yozilgan vaqti: {$b['created_at']}</i>";

        return [$text, ['inline_keyboard' => [
            [['text' => '❌ Navbatni bekor qilish', 'callback_data' => "adm_del:{$b['id']}"]],
            [['text' => '⬅️ Orqaga', 'callback_data' => "adm_day:{$b['date']}"]],
        ]]];
    }

    /** Admin: bugungi yoki ertangi navbatlar ro'yxati */
    private function sendAdminList(int $chatId, string $which): void
    {
        $date     = $this->schedule->now()->modify($which)->format('Y-m-d');
        $bookings = $this->db->bookingsByDate($date);
        $text     = ($which === 'today' ? '📒 Bugun' : '📅 Ertaga') . ", <b>{$this->schedule->label($date)}</b> — "
            . count($bookings) . " ta mijoz\n";

        foreach ($bookings as $b) {
            $text .= "\n<b>{$b['time']}</b> — {$this->e($b['name'])}" . ($b['username'] ? " (@{$b['username']})" : '')
                . "\n      📱 {$this->e($b['phone'])}";
            if ($b['service']) {
                $text .= "\n      ✂️ {$this->e($b['service'])}";
            }
            if ($b['note']) {
                $text .= "\n      ✍️ <i>{$this->e($b['note'])}</i>";
            }
        }

        $kb = isset($this->schedule->availableDays()[$date])
            ? ['inline_keyboard' => [[['text' => '🛠 Shu kunni boshqarish', 'callback_data' => "adm_day:{$date}"]]]]
            : null;
        $this->tg->sendMessage($chatId, $text, $kb);
    }

    private function infoText(): string
    {
        $c    = $this->config;
        $text = "💈 <b>{$this->e($c['shop_name'])}</b>\n\n"
            . "📍 Manzil: {$this->e($c['address'])}\n"
            . "📞 Telefon: {$this->e($c['shop_phone'])}\n"
            . "🕘 Ish vaqti: {$c['work_start']} – {$c['work_end']}\n"
            . "⏱ Bitta navbat: {$c['slot_minutes']} daqiqa";

        if ($this->services() !== []) {
            $text .= "\n\n💰 <b>Narxlar:</b>";
            foreach ($this->services() as $s) {
                $text .= "\n• {$this->e($s['name'])} — " . $this->price($s['price']);
            }
        }
        return $text;
    }

    private function bookingSummary(array $d): string
    {
        return "🗓 Sana: <b>{$this->schedule->label($d['date'])}</b>\n"
            . "🕒 Vaqt: <b>{$d['time']}</b>\n"
            . (!empty($d['service']) ? "✂️ Xizmat: <b>{$this->e($d['service'])}</b>\n" : '')
            . "📱 Telefon: <b>{$this->e($d['phone'])}</b>\n"
            . "✍️ Izoh: " . (empty($d['note']) ? '—' : "<i>{$this->e($d['note'])}</i>");
    }

    // =====================================================================
    //  Yordamchi funksiyalar
    // =====================================================================

    private function mainMenu(int $userId): array
    {
        $rows = [
            [['text' => self::BTN_BOOK]],
            [['text' => self::BTN_MY], ['text' => self::BTN_INFO]],
        ];
        if ($this->isAdmin($userId)) {
            $rows[] = [['text' => self::BTN_ADM_TODAY], ['text' => self::BTN_ADM_TOMORROW]];
            $rows[] = [['text' => self::BTN_ADM_MANAGE]];
        }
        return ['keyboard' => $rows, 'resize_keyboard' => true];
    }

    private function phoneKeyboard(int $userId): array
    {
        $rows = [[['text' => '📱 Raqamni yuborish', 'request_contact' => true]]];

        $last = $this->db->lastPhone($userId);
        if ($last) {
            $rows[] = [['text' => $last]]; // bosilsa, raqam matn sifatida keladi
        }
        $rows[] = [['text' => self::BTN_CANCEL]];

        return ['keyboard' => $rows, 'resize_keyboard' => true];
    }

    /** Kunning hali o'tmagan vaqtlari: ['10:00' => null (bo'sh) yoki navbat qatori] */
    private function slotsMapFuture(string $date): array
    {
        $booked = $this->db->slotsMap($date);
        $map    = [];
        foreach ($this->schedule->futureSlots($date) as $time) {
            $map[$time] = $booked[$time] ?? null;
        }
        return $map;
    }

    /**
     * Telefonni bir xil ko'rinishga keltiradi: +998901234567
     * Noto'g'ri bo'lsa null qaytaradi.
     */
    public function normalizePhone(string $raw): ?string
    {
        $digits = preg_replace('/\D/', '', $raw);

        if (strlen($digits) === 9) {          // 901234567
            $digits = '998' . $digits;
        }
        if (preg_match('/^998\d{9}$/', $digits)) {
            return '+' . $digits;
        }
        if (preg_match('/^\d{10,15}$/', $digits) && str_starts_with(trim($raw), '+')) {
            return '+' . $digits;               // chet el raqami
        }
        return null;
    }

    private function services(): array
    {
        return $this->config['services'] ?? [];
    }

    private function reminderMinutes(): int
    {
        return (int) ($this->config['reminder_minutes'] ?? 60);
    }

    /** 50000 → "50 000 so'm" */
    private function price(int $amount): string
    {
        return number_format($amount, 0, '', ' ') . " so'm";
    }

    private function notifyAdmin(string $text): void
    {
        if (!empty($this->config['admin_id'])) {
            $this->tg->sendMessage((int) $this->config['admin_id'], $text);
        }
    }

    private function isAdmin(int $userId): bool
    {
        return !empty($this->config['admin_id']) && (int) $this->config['admin_id'] === $userId;
    }

    private function nowString(): string
    {
        return $this->schedule->now()->format('Y-m-d H:i');
    }

    /** HTML uchun xavfsiz qilish (XSS'ga o'xshash muammolarning oldini olish) */
    private function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES);
    }
}
