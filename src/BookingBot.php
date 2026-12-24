<?php

/**
 * Arslonbek Barbershop: navbatga yozilish boti.
 *
 * Bu faylda mijoz qismi. Usta paneli AdminPanel.php da,
 * avtomatik eslatmalar Reminders.php da, sahifa so'rovlari PageApi.php da.
 *
 * Navbat olish: xizmat → kun → vaqt → (ism → telefon, faqat birinchi marta) → izoh → tasdiqlash
 */
class BookingBot
{
    use AdminPanel;
    use Reminders;
    use PageApi;
    use Extras;

    // Mijoz tugmalari
    private const BTN_BOOK    = '✂️ Navbatga yozilish';
    private const BTN_MY      = '📋 Mening navbatlarim';
    private const BTN_INFO    = 'ℹ️ Manzil va narxlar';
    private const BTN_WINDOW  = '📅 Jadvalni ochish';
    private const BTN_CLASSIC = '📝 Oynasiz yozilish';
    private const BTN_HOME    = '⬅️ Bosh menyu';
    private const BTN_SKIP    = '➡️ Izohsiz davom etish';
    private const BTN_OPEN    = '📅 Ochish'; // sahifani ochadi

    // Usta tugmalari
    private const BTN_ALL      = '📒 Barcha navbatlar';
    private const BTN_TODAY    = '☀️ Bugun';
    private const BTN_TOMORROW = '🌙 Ertaga';
    private const BTN_ADD      = "➕ Mijoz qo'shish";
    private const BTN_MANAGE   = '🛠 Ish jadvali';
    private const BTN_NOPHONE  = '➡️ Raqamsiz saqlash';

    private const NOTE_MAX           = 300;
    private const MESSAGE_MAX        = 3500;    // Telegram bitta xabarga 4096 belgi sig'diradi
    private const DAY_REMINDER_UNTIL = '23:00'; // kech yoqilgan bot tunda bezovta qilmasin
    private const KEEP_BACKUPS       = 14;
    private const BROADCAST_MAX      = 1000;
    private const OUTBOX_BATCH       = 20;      // hammaga xabar: bir aylanishda nechtasi yuboriladi
    private const VISIT_DAYS         = 2;       // «kelmadi» belgisini necha kun orqaga qo'yish mumkin
    private const EXPIRED            = "Bu tugma eskirgan. Menyudan qaytadan boshlang.";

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
        } elseif (isset($update['callback_query']['message'])) {
            $this->handleCallback($update['callback_query']);
        }
    }

    // =====================================================================
    //  Xabarlar
    // =====================================================================

    private function handleMessage(array $message): void
    {
        if (($message['chat']['type'] ?? '') !== 'private') {
            return; // faqat shaxsiy chatda ishlaymiz
        }

        $chatId = (int) $message['chat']['id'];
        $userId = (int) $message['from']['id'];
        $text   = trim($message['text'] ?? '');

        // Usta yuborgan rasm galereyaga qo'shiladi
        if (isset($message['photo']) && $this->isAdmin($userId)) {
            $this->receivePhoto($chatId, $message);
            return;
        }

        if (isset($message['web_app_data'])) {
            $this->receiveWindow($chatId, $userId, (string) ($message['web_app_data']['data'] ?? ''));
            return;
        }

        // Sahifadagi tanlov: t.me/bot?start=n-0-20261223-1500 (xizmat, kun, vaqt) yoki start=my
        if (preg_match('/^\/start n-(\d{1,2})-(\d{4})(\d\d)(\d\d)-(\d\d)(\d\d)$/', $text, $m)) {
            $this->db->clearState($userId);
            $this->bookFromPage($chatId, $userId, (int) $m[1], "{$m[2]}-{$m[3]}-{$m[4]}", "{$m[5]}:{$m[6]}");
            return;
        }
        if ($text === '/start my') { // sahifa botga ulana olmaganda shu yerga yuboradi
            $this->db->clearState($userId);
            $this->sendMyBookings($chatId, $userId);
            return;
        }
        if (str_starts_with($text, '/start ')) {
            $text = '/start';
        }

        // Hamma ish sahifada: chatda faqat xabarlar va «Ochish» tugmasi
        if ($this->pageMode()) {
            if ($text === '/panel' && $this->isAdmin($userId)) { // zaxira: sahifa ishlamay qolsa
                $this->db->clearState($userId);
                $this->tg->sendMessage($chatId, "🔑 Zaxira tugmalar. Yopish uchun: /start", [
                    'keyboard' => $this->adminMenuRows(), 'resize_keyboard' => true,
                ]);
                return;
            }
            if (in_array($text, ['/start', self::BTN_HOME, self::BTN_BOOK, self::BTN_MY, self::BTN_INFO, self::BTN_WINDOW, self::BTN_CLASSIC], true)) {
                $this->db->clearState($userId);
                $this->tg->sendMessage($chatId, $text === '/start'
                    ? "Assalomu alaykum, <b>{$this->e($message['from']['first_name'] ?? '')}</b>! 💈\n<b>{$this->e($this->config['shop_name'])}</b> ga xush kelibsiz."
                    : "Endi hammasi sahifada.", ['remove_keyboard' => true]);
                $this->sendOpen($chatId, $userId);
                return;
            }
        }

        // Menyu tugmalari har qanday bosqichda ishlaydi
        switch ($text) {
            case '/start':
                $this->db->clearState($userId);
                $this->sendWelcome($chatId, $userId, $message['from']['first_name'] ?? '');
                return;
            case '/myid':
                $this->tg->sendMessage($chatId, "Sizning ID: <code>{$userId}</code>");
                return;
            case self::BTN_HOME:
                $this->db->clearState($userId);
                $this->tg->sendMessage($chatId, "Bosh menyu 👇", $this->mainMenu($userId));
                return;
            case self::BTN_BOOK:
                $this->startBooking($chatId, $userId, true);
                return;
            case self::BTN_CLASSIC:
                $this->startBooking($chatId, $userId, false);
                return;
            case self::BTN_MY:
                $this->db->clearState($userId);
                $this->sendMyBookings($chatId, $userId);
                return;
            case self::BTN_INFO:
                $this->db->clearState($userId);
                $this->sendInfo($chatId, $userId);
                return;
        }
        if ($this->isAdmin($userId) && $this->handleAdminMessage($chatId, $userId, $text)) {
            return;
        }

        // Bot javob kutayotgan bosqichlar
        $state = $this->db->getState($userId);
        match ($state['step']) {
            'name'   => $this->receiveName($chatId, $userId, $text, $state['data']),
            'phone'  => $this->receivePhone($chatId, $userId, $message, $state['data']),
            'note'   => $this->receiveNote($chatId, $userId, $text, $state['data']),
            'aname'  => $this->receiveAdminName($chatId, $userId, $text, $state['data']),
            'aphone' => $this->receiveAdminPhone($chatId, $userId, $message, $state['data']),
            'rnote'  => $this->receiveRatingNote($chatId, $userId, $text, $state['data']),
            default  => $this->pageMode()
                ? $this->sendOpen($chatId, $userId)
                : $this->tg->sendMessage($chatId, "Iltimos, menyudan tanlang 👇", $this->mainMenu($userId)),
        };
    }

    /** Sahifa yoqilganmi (config: publish_schedule va webapp_url) */
    private function pageMode(): bool
    {
        return !empty($this->config['publish_schedule']) && !empty($this->config['webapp_url']);
    }

    private function sendOpen(int $chatId, int $userId): void
    {
        $this->tg->sendMessage($chatId, $this->isAdmin($userId)
            ? "Hamma navbatlar, mijoz qo'shish va ish jadvali shu yerda 👇"
            : "Navbat olish, vaqtini o'zgartirish va bekor qilish shu yerda 👇", $this->openButton());
    }

    /** Sahifani ochadigan tugma. $tab: 'mine' bo'lsa navbatlar ochiladi. */
    private function openButton(string $tab = ''): ?array
    {
        return !$this->pageMode() ? null : ['inline_keyboard' => [[[
            'text' => self::BTN_OPEN, 'web_app' => ['url' => $this->config['webapp_url'] . ($tab !== '' ? "?tab={$tab}" : '')],
        ]]]];
    }

    /** Matnda ko'rsatiladigan tugma nomi */
    private function buttonName(string $chatButton): string
    {
        return '«' . ($this->pageMode() ? self::BTN_OPEN : $chatButton) . '»';
    }

    private function sendWelcome(int $chatId, int $userId, string $firstName): void
    {
        $text = "Assalomu alaykum, <b>{$this->e($firstName)}</b>! 💈\n"
            . "<b>{$this->e($this->config['shop_name'])}</b> ga xush kelibsiz.\n\n"
            . "Bu yerda navbatga yozilasiz, vaqtini o'zgartirasiz yoki bekor qilasiz.";
        if ($this->isAdmin($userId)) {
            $text .= "\n\n🔑 Sizda usta tugmalari ham bor.";
        }
        $this->tg->sendMessage($chatId, $text, $this->mainMenu($userId));
    }

    private function sendInfo(int $chatId, int $userId): void
    {
        $c    = $this->config;
        $text = "💈 <b>{$this->e($c['shop_name'])}</b>\n\n"
            . "📍 {$this->e($c['address'])}\n"
            . "📞 {$this->e($c['shop_phone'])}\n"
            . "🕙 {$c['work_start']}–{$c['work_end']}, tushlik {$c['break_start']}–{$c['break_end']}\n"
            . $this->daysOffText()
            . "💰 <b>Narxlar</b>";
        foreach ($this->config['services'] as $s) {
            $text .= "\n• {$this->e($s['name'])}: <b>{$this->price($s['price'])}</b>, {$this->duration($s['minutes'])}";
        }
        $this->tg->sendMessage($chatId, $text . "\n\n" . $this->rulesText(), $this->mainMenu($userId));

        $loc = $c['location'] ?? null;
        if (!empty($loc['lat']) && !empty($loc['lng'])) {
            $this->tg->sendLocation($chatId, (float) $loc['lat'], (float) $loc['lng']);
        }
    }

    // =====================================================================
    //  Navbat olish
    // =====================================================================

    private function startBooking(int $chatId, int $userId, bool $useWindow): void
    {
        $this->db->clearState($userId);
        if ($this->limitReached($userId)) {
            $this->sendLimit($chatId, $userId);
            return;
        }
        if ($useWindow && $this->windowUrl($userId) !== null) {
            $this->sendWindowButton($chatId, $userId, "«" . self::BTN_WINDOW . "» tugmasini bosib, qulay vaqtni tanlang 👇");
            return;
        }
        $this->db->setState($userId, 'pick', ['mode' => 'client']);
        $this->show($chatId, null, $this->servicesView());
    }

    private function limitReached(int $userId): bool
    {
        return count($this->db->upcoming($userId, $this->nowString())) >= $this->config['max_active_bookings'];
    }

    private function sendLimit(int $chatId, int $userId): void
    {
        $this->tg->sendMessage(
            $chatId,
            "Sizda {$this->config['max_active_bookings']} ta navbat bor, bundan ko'p olib bo'lmaydi.\n"
            . "Vaqtini o'zgartirish yoki bekor qilish: " . $this->buttonName(self::BTN_MY),
            $this->mainMenu($userId)
        );
    }

    /** Vaqt tanlandi. Tanish mijozdan ism va telefon qayta so'ralmaydi. */
    private function afterPick(int $chatId, int $userId, array $data): void
    {
        $this->tg->sendMessage($chatId, "✅ <b>{$this->when($data)}</b>\n✂️ {$this->serviceText($data)}");

        $client = $this->db->client($userId);
        if ($client === null) {
            $this->askName($chatId, $userId, $data);
        } else {
            $this->askNote($chatId, $userId, $data + $client);
        }
    }

    private function askName(int $chatId, int $userId, array $data): void
    {
        $this->db->setState($userId, 'name', $data);
        $this->tg->sendMessage($chatId, "👤 Ismingizni yozing:", $this->homeKeyboard());
    }

    private function receiveName(int $chatId, int $userId, string $text, array $data): void
    {
        $name = $this->cleanName($text);
        if ($name === null) {
            $this->tg->sendMessage($chatId, "Ismingizni harflar bilan yozing, masalan: <b>Jasur</b>", $this->homeKeyboard());
            return;
        }
        $data['name'] = $name;
        $this->db->setState($userId, 'phone', $data);
        $this->tg->sendMessage(
            $chatId,
            "📱 Telefon raqamingizni yuboring. Kerak bo'lsa, usta siz bilan bog'lanadi.\n\n"
            . "Pastdagi tugmani bosing yoki yozing: <code>901234567</code>",
            $this->phoneKeyboard()
        );
    }

    private function receivePhone(int $chatId, int $userId, array $message, array $data): void
    {
        $phone = $this->normalizePhone($message['contact']['phone_number'] ?? ($message['text'] ?? ''), isset($message['contact']));
        if ($phone === null) {
            $this->tg->sendMessage(
                $chatId,
                "Raqam to'liq emas. Masalan: <code>901234567</code>\nYoki pastdagi «📱 Raqamni yuborish» tugmasini bosing.",
                $this->phoneKeyboard()
            );
            return;
        }
        $data['phone'] = $phone;
        $this->db->saveClient($userId, $data['name'], $phone);

        if (array_key_exists('note', $data)) { // ism yoki raqamni tuzatgan, izoh oldin yozilgan
            $this->askConfirm($chatId, $userId, $data);
        } else {
            $this->askNote($chatId, $userId, $data);
        }
    }

    private function askNote(int $chatId, int $userId, array $data): void
    {
        $this->db->setState($userId, 'note', $data);
        $this->tg->sendMessage(
            $chatId,
            "✍️ Ustaga aytadigan gapingiz bormi? Yozib qoldiring.\nMasalan: <i>yonlarini kaltaroq qiling</i>",
            ['keyboard' => [[['text' => self::BTN_SKIP]], [['text' => self::BTN_HOME]]], 'resize_keyboard' => true]
        );
    }

    private function receiveNote(int $chatId, int $userId, string $text, array $data): void
    {
        if ($text === '' || mb_strlen($text) > self::NOTE_MAX) {
            $this->tg->sendMessage($chatId, $text === ''
                ? "Izohni matn qilib yozing yoki «" . self::BTN_SKIP . "» ni bosing."
                : "Izoh uzun bo'lib ketdi, " . self::NOTE_MAX . " belgidan oshmasin.");
            return;
        }
        $data['note'] = $text === self::BTN_SKIP ? null : $text;
        $this->askConfirm($chatId, $userId, $data);
    }

    private function askConfirm(int $chatId, int $userId, array $data): void
    {
        $this->db->setState($userId, 'confirm', $data);
        $this->tg->sendMessage($chatId, "Oxirgi qadam 👇", ['remove_keyboard' => true]);
        $this->tg->sendMessage($chatId, "<b>Hammasi to'g'rimi?</b>\n\n" . $this->summary($data), ['inline_keyboard' => [
            [['text' => '✅ Ha, tasdiqlayman', 'callback_data' => 'confirm']],
            [['text' => '✏️ Ism yoki raqam', 'callback_data' => 'editme'], ['text' => '❌ Kerak emas', 'callback_data' => 'abort']],
        ]]);
    }

    private function confirmBooking(array $cb, int $chatId, int $messageId, int $userId): void
    {
        $state = $this->db->getState($userId);
        if ($state['step'] !== 'confirm') {
            $this->expire($cb, $chatId, $messageId);
            return;
        }
        $d = $state['data'];
        $this->db->clearState($userId);

        if ($this->limitReached($userId)) {
            $this->tg->answerCallback($cb['id']);
            $this->tg->editMessage($chatId, $messageId, "Navbat olinmadi.");
            $this->sendLimit($chatId, $userId);
            return;
        }

        $username = $cb['from']['username'] ?? null;
        $id = !$this->bookable($d['date'], $d['time'], $d['minutes']) ? null : $this->db->addBooking([
            'user_id' => $userId, 'username' => $username,
            'name' => $d['name'], 'phone' => $d['phone'], 'note' => $d['note'],
            'service' => $d['service'], 'price' => $d['price'], 'minutes' => $d['minutes'],
            'date' => $d['date'], 'time' => $d['time'],
        ] + $this->reminderFlags($d['date'], $d['time']), $this->config['max_active_bookings'], $this->nowString(), $this->loyaltyRule());

        if ($id === 0) { // shu orada sahifadan ham navbat olgan
            $this->tg->answerCallback($cb['id']);
            $this->tg->editMessage($chatId, $messageId, "Navbat olinmadi.");
            $this->sendLimit($chatId, $userId);
            return;
        }
        if ($id === null) {
            // Shu orada vaqt band bo'ldi yoki o'tib ketdi: xizmat o'sha, faqat vaqt qayta tanlanadi
            $this->tg->answerCallback($cb['id'], "Afsus, bu vaqt band bo'lib qoldi. Boshqasini tanlang.", true);
            $pick = ['mode' => 'client', 'service' => $d['service'], 'price' => $d['price'], 'minutes' => $d['minutes']];
            $this->db->setState($userId, 'pick', $pick);
            $this->tg->editMessage($chatId, $messageId, "Bu vaqt band bo'lib qoldi.");
            $this->tg->sendMessage($chatId, "Boshqa vaqt tanlang 👇", $this->mainMenu($userId));
            $this->show($chatId, null, $this->daysView($pick));
            return;
        }

        $this->tg->answerCallback($cb['id'], "Navbat olindi!");
        $this->tg->editMessage(
            $chatId,
            $messageId,
            "✅ Tasdiqlandi"
        );
        $this->sendBooked($userId, $this->db->booking($id));
    }

    /** Navbat olindi: mijozga tasdiq, ustaga xabar. Chatda ham, sahifada ham shu ishlaydi. */
    private function sendBooked(int $userId, array $b): void
    {
        $gift = !empty($b['discount']) ? "\n\n🎁 <b>Sodiqlik sovg'asi:</b> bu navbat chegirmali narxda!" : '';
        $this->tg->sendMessage(
            $userId,
            "🎉 <b>Navbatingiz band qilindi!</b>\n\n" . $this->summary(['username' => null] + $b) . $gift
            . "\n\n📍 {$this->e($this->config['address'])}\n📞 {$this->e($this->config['shop_phone'])}\n\n" . $this->rulesText(),
            $this->mainMenu($userId)
        );
        $missed = $this->noShowsBefore($b, $this->db->noShowCounts());
        $this->notifyAdmins("🆕 <b>Yangi navbat</b>\n\n" . $this->summary($b)
            . ($missed > 0 ? "\n\n⚠️ Bu mijoz oldin {$missed} marta kelmagan. Qo'ng'iroq qilib so'rab qo'ying." : ''));
    }

    // =====================================================================
    //  Xabar ostidagi tugmalar
    // =====================================================================

    private function handleCallback(array $cb): void
    {
        $chatId    = (int) $cb['message']['chat']['id'];
        $messageId = (int) $cb['message']['message_id'];
        $userId    = (int) $cb['from']['id'];
        [$action, $value] = array_pad(explode(':', $cb['data'] ?? '', 2), 2, '');

        if (str_starts_with($action, 'adm_')) {
            if ($this->isAdmin($userId)) {
                $this->handleAdminCallback($cb, $chatId, $messageId, $userId, $action, $value);
            } else {
                $this->tg->answerCallback($cb['id'], "Bu tugma faqat usta uchun", true);
            }
            return;
        }

        switch ($action) {
            // Xizmat, kun, vaqt tanlash (mijoz, vaqtni o'zgartirish va usta uchun bir xil)
            case 'svcs':
            case 'svc':
            case 'days':
            case 'day':
            case 'time':
                $this->pick($cb, $chatId, $messageId, $userId, $action, $value);
                return;
            case 'busy':
                $this->tg->answerCallback($cb['id'], "🔴 Bu vaqt band. 🟢 bo'sh vaqtni tanlang.", true);
                return;

            // Navbat olish
            case 'confirm':
                $this->confirmBooking($cb, $chatId, $messageId, $userId);
                return;
            case 'editme':
                $state = $this->db->getState($userId);
                if ($state['step'] !== 'confirm') {
                    $this->expire($cb, $chatId, $messageId);
                    return;
                }
                $this->tg->answerCallback($cb['id']);
                $this->tg->editMessage($chatId, $messageId, "✏️ Ism va raqamni yangilaymiz.");
                $this->askName($chatId, $userId, $state['data']);
                return;
            case 'abort':
                $this->db->clearState($userId);
                $this->tg->answerCallback($cb['id']);
                $this->tg->editMessage($chatId, $messageId, "Navbat olinmadi.");
                $this->tg->sendMessage($chatId, "Bosh menyu 👇", $this->mainMenu($userId));
                return;
            case 'mvok':
                $this->confirmMove($cb, $chatId, $messageId, $userId);
                return;
            case 'rate':
                $this->rateCallback($cb, $chatId, $messageId, $userId, $value);
                return;
            case 'rnoteskip':
                $this->skipRatingNote($cb, $chatId, $messageId, $userId);
                return;
        }

        // O'z navbati ustidagi amallar. Birovning navbatiga tegib bo'lmaydi.
        $b = in_array($action, ['my', 'mv', 'del', 'delyes', 'keep', 'ok'], true) ? $this->db->booking((int) $value) : null;
        if ($b === null || (int) $b['user_id'] !== $userId) {
            $this->expire($cb, $chatId, $messageId);
            return;
        }
        if ($b['status'] !== 'active' || $this->schedule->isPast($b['date'], $b['time'])) {
            $this->tg->answerCallback($cb['id']);
            $this->tg->editMessage($chatId, $messageId, $b['status'] !== 'active' ? "❌ Bu navbat bekor qilingan." : "Bu navbat vaqti o'tib ketgan.");
            return;
        }

        switch ($action) {
            case 'my':
            case 'keep':
                $this->db->clearState($userId);
                $this->tg->answerCallback($cb['id'], $action === 'keep' ? "Navbatingiz joyida qoldi" : '');
                $this->show($chatId, $messageId, $this->myCard($b));
                break;
            case 'ok':
                $this->db->markComing((int) $b['id']);
                $this->tg->answerCallback($cb['id'], "Rahmat, kutamiz!");
                $this->tg->editMessage($chatId, $messageId, "👍 Rahmat, kutamiz!\n\n🗓 <b>{$this->when($b)}</b>\n📍 {$this->e($this->config['address'])}");
                break;
            case 'mv':
                $this->tg->answerCallback($cb['id']);
                $this->startMove($chatId, $messageId, $userId, $b);
                break;
            case 'del':
                $this->tg->answerCallback($cb['id']);
                $this->show($chatId, $messageId, $this->cancelView($b));
                break;
            case 'delyes':
                $this->cancelByClient($cb, $chatId, $messageId, $userId, $b);
                break;
        }
    }

    /**
     * Xizmat → kun → vaqt. Holatdagi 'mode':
     *   client: mijoz navbat olyapti, move: navbat ko'chirilyapti, admin: usta mijoz qo'shyapti
     */
    private function pick(array $cb, int $chatId, int $messageId, int $userId, string $action, string $value): void
    {
        $state = $this->db->getState($userId);
        $data  = $state['data'];
        $mode  = $data['mode'] ?? '';
        if ($state['step'] !== 'pick' || ($mode === 'admin' && !$this->isAdmin($userId))) {
            $this->expire($cb, $chatId, $messageId);
            return;
        }

        if ($action === 'svcs' && $mode !== 'move') {
            $this->tg->answerCallback($cb['id']);
            $this->show($chatId, $messageId, $this->servicesView());
            return;
        }
        if ($action === 'svc' && $mode !== 'move' && isset($this->config['services'][(int) $value])) {
            $service = $this->config['services'][(int) $value];
            $data    = ['mode' => $mode, 'service' => $service['name'], 'price' => $service['price'], 'minutes' => $service['minutes']];
            $this->db->setState($userId, 'pick', $data);
            $this->tg->answerCallback($cb['id']);
            $this->show($chatId, $messageId, $this->daysView($data));
            return;
        }
        if (!isset($data['minutes'])) { // xizmat tanlanmagan, eski xabardagi tugma bosildi
            $this->expire($cb, $chatId, $messageId);
            return;
        }

        if ($action === 'day' && $this->isOpen($value)) {
            $this->tg->answerCallback($cb['id']);
            $this->show($chatId, $messageId, $this->timesView($data, $value));
            return;
        }
        if ($action === 'time') {
            [$date, $time] = array_pad(explode(' ', $value, 2), 2, '');
            if (!$this->bookable($date, $time, $data['minutes'], $data['id'] ?? 0)) {
                $this->tg->answerCallback($cb['id'], "Bu vaqt endi bo'sh emas. Boshqasini tanlang.", true);
                $this->show($chatId, $messageId, $this->isOpen($date) ? $this->timesView($data, $date) : $this->daysView($data));
                return;
            }
            $data['date'] = $date;
            $data['time'] = $time;
            $this->tg->answerCallback($cb['id']);
            if ($mode === 'move') {
                $this->askMoveConfirm($chatId, $messageId, $userId, $data);
            } elseif ($mode === 'admin') {
                $this->askAdminName($chatId, $messageId, $userId, $data);
            } else {
                $this->tg->editMessage($chatId, $messageId, "Vaqt tanlandi 👇");
                $this->afterPick($chatId, $userId, $data);
            }
            return;
        }

        $this->tg->answerCallback($cb['id']);
        $this->show($chatId, $messageId, $this->daysView($data));
    }

    private function expire(array $cb, int $chatId, int $messageId): void
    {
        $this->tg->answerCallback($cb['id'], self::EXPIRED, true);
        $this->tg->editMessage($chatId, $messageId, "⌛ " . self::EXPIRED);
    }

    // =====================================================================
    //  Navbat vaqtini o'zgartirish
    // =====================================================================

    /** Nega o'zgartirib bo'lmaydi? Mumkin bo'lsa null. */
    private function moveProblem(array $b): ?string
    {
        if ($b['date'] <= $this->schedule->today()) {
            return "Navbat bugun, vaqtini o'zgartirib bo'lmaydi. Kela olmasangiz, bekor qilishingiz mumkin.";
        }
        if ((int) $b['changes'] >= $this->config['max_changes']) {
            return "Siz bu navbatni {$this->config['max_changes']} marta o'zgartirgansiz, boshqa o'zgartirib bo'lmaydi.";
        }
        return null;
    }

    private function startMove(int $chatId, ?int $messageId, int $userId, array $b): void
    {
        $problem = $this->moveProblem($b);
        if ($problem !== null) {
            $this->db->clearState($userId);
            $this->show($chatId, $messageId, [
                "⚠️ {$problem}\n\nNavbatingiz: <b>{$this->when($b)}</b>",
                ['inline_keyboard' => [
                    [['text' => '👍 Navbat qolsin', 'callback_data' => "keep:{$b['id']}"]],
                    [['text' => '❌ Bekor qilish', 'callback_data' => "del:{$b['id']}"]],
                ]],
            ]);
            return;
        }
        $data = $this->moveData($b, 'client');
        $this->db->setState($userId, 'pick', $data);
        $this->show($chatId, $messageId, $this->daysView($data));
    }

    private function moveData(array $b, string $by): array
    {
        return [
            'mode' => 'move', 'by' => $by, 'id' => (int) $b['id'], 'old' => $this->when($b),
            'service' => $b['service'], 'price' => $b['price'], 'minutes' => (int) $b['minutes'],
        ];
    }

    private function askMoveConfirm(int $chatId, ?int $messageId, int $userId, array $data): void
    {
        $b = $this->db->booking($data['id']);
        if ($data['date'] === $b['date'] && $data['time'] === $b['time']) {
            $this->show($chatId, $messageId, [
                "Bu navbatning hozirgi vaqti. Boshqa vaqt tanlang 👇",
                $this->timesView($data, $data['date'])[1],
            ]);
            return;
        }

        $this->db->setState($userId, 'moveconfirm', $data);
        $text = "🔄 <b>Vaqt o'zgartirilsinmi?</b>\n\nEski: {$data['old']}\nYangi: <b>{$this->when($data)}</b>";
        if ($data['by'] === 'client') {
            $left  = $this->config['max_changes'] - (int) $b['changes'] - 1;
            $text .= "\n\n" . match (true) {
                $data['date'] === $this->schedule->today() => "Yangi vaqt bugunga, keyin uni faqat bekor qila olasiz.",
                $left > 0 => "Bundan keyin yana {$left} marta o'zgartira olasiz.",
                default   => "Bu oxirgi o'zgartirish, keyin faqat bekor qila olasiz.",
            };
        }
        $back = $data['by'] === 'admin' ? "adm_bk:{$b['id']}" : "keep:{$b['id']}";
        $this->show($chatId, $messageId, [$text, ['inline_keyboard' => [
            [['text' => "✅ Ha, o'zgartirilsin", 'callback_data' => 'mvok']],
            [['text' => "Yo'q, eskisi qolsin", 'callback_data' => $back]],
        ]]]);
    }

    private function confirmMove(array $cb, int $chatId, int $messageId, int $userId): void
    {
        $state   = $this->db->getState($userId);
        $d       = $state['data'];
        $b       = $state['step'] === 'moveconfirm' ? $this->db->booking($d['id']) : null;
        $byAdmin = ($d['by'] ?? '') === 'admin';
        if ($b === null || $b['status'] !== 'active' || ($byAdmin ? !$this->isAdmin($userId) : (int) $b['user_id'] !== $userId)) {
            $this->expire($cb, $chatId, $messageId);
            return;
        }
        // Tugma kech bosilgan bo'lishi mumkin, masalan yarim tundan keyin
        if (!$byAdmin && $this->moveProblem($b) !== null) {
            $this->tg->answerCallback($cb['id']);
            $this->startMove($chatId, $messageId, $userId, $b);
            return;
        }

        $flags = $this->reminderFlags($d['date'], $d['time']);
        $moved = $this->bookable($d['date'], $d['time'], $d['minutes'], $d['id'])
            && $this->db->moveBooking($d['id'], $d['date'], $d['time'], !$byAdmin, $flags['day_reminded'], $flags['reminded'], $this->config['max_changes']);
        $fresh = $moved || $byAdmin ? null : $this->db->booking($d['id']);
        if ($fresh !== null && ($fresh['status'] !== 'active' || $this->moveProblem($fresh) !== null)) {
            // shu orada sahifadan o'zgartirilgan yoki bekor qilingan
            if ($fresh['status'] !== 'active') {
                $this->db->clearState($userId);
                $this->expire($cb, $chatId, $messageId);
                return;
            }
            $this->tg->answerCallback($cb['id']);
            $this->startMove($chatId, $messageId, $userId, $fresh);
            return;
        }
        if (!$moved) {
            $this->tg->answerCallback($cb['id'], "Bu vaqt band bo'lib qoldi. Eski navbat joyida, boshqa vaqt tanlang.", true);
            unset($d['date'], $d['time']);
            $this->db->setState($userId, 'pick', $d);
            $this->show($chatId, $messageId, $this->daysView($d));
            return;
        }

        $this->db->clearState($userId);
        $this->tg->answerCallback($cb['id'], "Vaqt o'zgardi");
        $new = $this->db->booking($d['id']);

        if ($byAdmin) {
            $sent = $this->tellClient($new, $this->movedByShop($new, $d['old']));

            [$text, $kb] = $this->adminCard($new);
            $this->show($chatId, $messageId, ["🔄 <b>Vaqt o'zgardi.</b> {$sent}\n\n{$text}", $kb]);
            return;
        }
        [$text, $kb] = $this->myCard($new);
        $this->show($chatId, $messageId, ["✅ <b>Vaqt o'zgardi!</b>\n\n{$text}", $kb]);
        $this->notifyMoved($new, $d['old']);
    }

    private function movedByShop(array $new, string $old): string
    {
        return "🔄 <b>Usta navbatingiz vaqtini o'zgartirdi</b>\n\nEski: {$old}\nYangi: <b>{$this->when($new)}</b>\n\n"
            . "To'g'ri kelmasa, qo'ng'iroq qiling: {$this->e($this->config['shop_phone'])}";
    }

    private function notifyMoved(array $new, string $old): void
    {
        $this->notifyAdmins("🔄 <b>Mijoz vaqtini o'zgartirdi</b>\n\n👤 {$this->e($new['name'])}, {$this->e($new['phone'])}\n"
            . "Eski: {$old}\nYangi: <b>{$this->when($new)}</b>\n✂️ {$this->serviceText($new)}");
    }

    // =====================================================================
    //  Navbatni bekor qilish
    // =====================================================================

    private function isLate(array $b): bool
    {
        return $this->schedule->minutesUntil($b['date'], $b['time']) < $this->config['late_cancel_hours'] * 60;
    }

    private function timeLeft(array $b): string
    {
        return $this->duration(max(1, $this->schedule->minutesUntil($b['date'], $b['time'])));
    }

    private function cancelView(array $b): array
    {
        $text = $this->isLate($b)
            ? "⚠️ <b>Navbatingizga {$this->timeLeft($b)} qoldi</b>\n\n"
                . "Usta sizni kutyapti. Iltimos, avval qo'ng'iroq qilib aytib qo'ying:\n📞 <b>{$this->e($this->config['shop_phone'])}</b>\n\n"
                . "Keyin bekor qilishingiz mumkin.\n\n🗓 {$this->when($b)}"
            : "<b>Navbat bekor qilinsinmi?</b>\n\n🗓 {$this->when($b)}\n✂️ {$this->serviceText($b)}";
        return [$text, ['inline_keyboard' => [
            [['text' => '👍 Navbat qolsin', 'callback_data' => "keep:{$b['id']}"]],
            [['text' => '❌ Ha, bekor qilinsin', 'callback_data' => "delyes:{$b['id']}"]],
        ]]];
    }

    private function cancelByClient(array $cb, int $chatId, int $messageId, int $userId, array $b): void
    {
        $this->db->clearState($userId);
        if (!$this->db->cancelBooking((int) $b['id'], 'client')) { // shu orada usta bekor qilgan
            $this->tg->answerCallback($cb['id']);
            $this->tg->editMessage($chatId, $messageId, "❌ Bu navbat bekor qilingan.");
            return;
        }
        $this->tg->answerCallback($cb['id'], "Navbat bekor qilindi");
        $this->tg->editMessage($chatId, $messageId, "❌ <b>Navbat bekor qilindi</b>\n\n🗓 {$this->when($b)}\n\nYana kelmoqchi bo'lsangiz: " . $this->buttonName(self::BTN_BOOK));

        $this->notifyCancelled($b);
    }

    private function notifyCancelled(array $b): void
    {
        $this->notifyAdmins("❌ <b>Mijoz navbatni bekor qildi</b>"
            . ($this->isLate($b) ? "\n⚠️ Navbatga {$this->timeLeft($b)} qolgan edi" : '')
            . "\n\n{$this->summary($b)}\n\n🟢 Bu vaqt endi bo'sh.");
    }

    // =====================================================================
    //  Navbat oynasi (Telegram Mini App, docs/index.html)
    // =====================================================================

    /**
     * Jadval manzilning "d" parametrida beriladi. Boshqa mijozlardan faqat band vaqt ko'rinadi,
     * ism va telefon hech qachon qo'shilmaydi.
     */
    private function windowUrl(int $userId): ?string
    {
        $base = $this->config['webapp_url'] ?? '';
        if ($base === '') {
            return null;
        }

        $json = json_encode($this->pageData($this->dayMasks()) + ['b' => $this->ownBookings($userId)], JSON_UNESCAPED_UNICODE);

        return $base . '?v=2&d=' . rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    /** Ochiq kunlar: har yarim soatga 1 bo'sh, 0 band, - o'tgan */
    private function dayMasks(): array
    {
        $days = [];
        foreach ($this->openDates() as $date) {
            $taken       = $this->takenRows($date);
            $days[$date] = implode('', array_map(fn($t) => match (true) {
                $this->schedule->isPast($date, $t)      => '-',
                $this->covering($taken, $t) === null    => '1',
                default                                 => '0',
            }, $this->schedule->cells()));
        }
        return $days;
    }

    /** Kunning navbatlari va yopilgan vaqtlari. Bir marta o'qiladi, keyin har katak xotirada tekshiriladi. */
    private function takenRows(string $date): array
    {
        return array_merge($this->db->dayBookings($date), $this->db->blocks($date));
    }

    /** [[id, sana, vaqt, xizmat, daqiqa, necha marta o'zgartira oladi, bekor qilishga kechmi, kelishini tasdiqlash]] */
    private function ownBookings(int $userId): array
    {
        return array_map(fn($b) => [
            (int) $b['id'], $b['date'], $b['time'], $b['service'], (int) $b['minutes'],
            $this->moveProblem($b) === null ? $this->config['max_changes'] - (int) $b['changes'] : 0,
            (int) $this->isLate($b),
            // kelishini tasdiqlash: 0 hali erta, 1 so'raladi, 2 tasdiqlagan
            $b['coming'] ? 2 : (int) ($b['date'] <= $this->schedule->tomorrow()),
            (int) $b['discount'], // 1: sodiqlik chegirmasi
        ], $this->db->upcoming($userId, $this->nowString()));
    }

    private function pageData(array $days): array
    {
        return [
            'n' => $this->config['shop_name'],
            'h' => "{$this->config['work_start']}–{$this->config['work_end']}",
            'l' => [$this->config['break_start'], $this->config['break_end']],
            'p' => $this->schedule->step(),
            's' => array_map(fn($s) => [$s['name'], $s['price'], $s['minutes']], $this->config['services']),
            't' => $this->schedule->cells(),
            'd' => (object) $days,
            'z' => intdiv($this->schedule->now()->getOffset(), 60), // vaqt mintaqasi, daqiqada (Toshkent: 300)
        ];
    }

    /**
     * Hamma ko'ra oladigan jadval, «Ochish» tugmasi uchun. Mijozlar haqida hech narsa yo'q.
     * O'tgan vaqt belgilanmaydi (uni sahifa o'zi hisoblaydi), aks holda fayl har yarim soatda o'zgarardi.
     */
    public function publicSchedule(string $botUsername, string $apiUrl = ''): string
    {
        $days = [];
        foreach ($this->openDates() as $date) {
            $taken       = $this->takenRows($date);
            $days[$date] = implode('', array_map(
                fn($t) => $this->covering($taken, $t) === null ? '1' : '0',
                $this->schedule->cells()
            ));
        }
        return json_encode($this->pageData($days) + ['u' => $botUsername, 'a' => $apiUrl], JSON_UNESCAPED_UNICODE);
    }

    /** Tugma har safar yangidan yuboriladi, shunda ichidagi jadval yangi bo'ladi */
    private function sendWindowButton(int $chatId, int $userId, string $text): void
    {
        if ($this->pageMode()) { // sahifa jadvalni o'zi oladi va kim ochganini biladi
            $this->tg->sendMessage($chatId, $text, $this->openButton());

            return;
        }
        $this->tg->sendMessage($chatId, $text, [
            'keyboard' => [
                [['text' => self::BTN_WINDOW, 'web_app' => ['url' => $this->windowUrl($userId)]]],
                [['text' => self::BTN_CLASSIC], ['text' => self::BTN_HOME]],
            ],
            'resize_keyboard' => true,
        ]);
    }

    /** Oynadan kelgan ma'lumotga ishonmaymiz: hammasini qayta tekshiramiz */
    private function receiveWindow(int $chatId, int $userId, string $json): void
    {
        $in   = json_decode($json, true);
        $in   = is_array($in) ? $in : [];
        $date = is_string($in['date'] ?? null) ? $in['date'] : '';
        $time = is_string($in['time'] ?? null) ? $in['time'] : '';
        $this->db->clearState($userId);

        // Mavjud navbat: vaqtini o'zgartirish yoki bekor qilish
        $id = $in['move'] ?? $in['cancel'] ?? null;
        if ($id !== null) {
            $b = is_int($id) ? $this->db->booking($id) : null;
            if ($b === null || (int) $b['user_id'] !== $userId || $b['status'] !== 'active' || $this->schedule->isPast($b['date'], $b['time'])) {
                $this->tg->sendMessage($chatId, "Bu navbat topilmadi yoki vaqti o'tgan.", $this->mainMenu($userId));
                return;
            }
            $this->tg->sendMessage($chatId, "Tasdiqlang 👇", $this->mainMenu($userId));
            if (!isset($in['move'])) {
                $this->show($chatId, null, $this->cancelView($b));
                return;
            }
            if ($this->moveProblem($b) !== null || !$this->bookable($date, $time, (int) $b['minutes'], (int) $b['id'])) {
                $this->startMove($chatId, null, $userId, $b); // sababini aytadi yoki yangi jadval beradi
                return;
            }
            $data = $this->moveData($b, 'client') + ['date' => $date, 'time' => $time];
            $this->db->setState($userId, 'pick', $data);
            $this->askMoveConfirm($chatId, null, $userId, $data);
            return;
        }

        $this->bookFromPage($chatId, $userId, is_int($in['svc'] ?? null) ? $in['svc'] : -1, $date, $time);
    }

    /** Sahifada tanlangan yangi navbat */
    private function bookFromPage(int $chatId, int $userId, int $svc, string $date, string $time): void
    {
        if ($this->limitReached($userId)) {
            $this->sendLimit($chatId, $userId);
            return;
        }
        $service = $this->config['services'][$svc] ?? null;
        if ($service === null || !$this->bookable($date, $time, $service['minutes'])) {
            $text = "Bu vaqt endi bo'sh emas. Jadval yangilandi, qaytadan tanlang 👇";
            if ($this->windowUrl($userId) !== null) {
                $this->sendWindowButton($chatId, $userId, $text);
            } else {
                $this->tg->sendMessage($chatId, $text, $this->mainMenu($userId));
            }
            return;
        }
        $this->afterPick($chatId, $userId, [
            'mode' => 'client', 'service' => $service['name'], 'price' => $service['price'],
            'minutes' => $service['minutes'], 'date' => $date, 'time' => $time,
        ]);
    }

    // =====================================================================
    //  Ko'rinishlar: [matn, tugmalar]
    // =====================================================================

    /** $messageId berilsa, o'sha xabar yangilanadi, bo'lmasa yangi xabar yuboriladi */
    private function show(int $chatId, ?int $messageId, array $view): void
    {
        [$text, $markup] = $view;
        if ($messageId === null) {
            $this->tg->sendMessage($chatId, $text, $markup);
        } else {
            $this->tg->editMessage($chatId, $messageId, $text, $markup);
        }
    }

    private function servicesView(): array
    {
        $rows = [];
        foreach ($this->config['services'] as $i => $s) {
            $rows[] = [['text' => "{$s['name']} · {$this->price($s['price'])}", 'callback_data' => "svc:{$i}"]];
        }
        return ["✂️ <b>Qaysi xizmat kerak?</b>", ['inline_keyboard' => $rows]];
    }

    private function daysView(array $data): array
    {
        $buttons = [];
        foreach ($this->openDates() as $date) {
            $free = count(array_filter($this->startTimes($date, $data['minutes'], $data['id'] ?? 0)));
            if ($free > 0) {
                $buttons[] = ['text' => "{$this->schedule->shortLabel($date)} · {$free} ta", 'callback_data' => "day:{$date}"];
            }
        }
        $rows   = array_chunk($buttons, 2);
        $rows[] = [['text' => '⬅️ Orqaga', 'callback_data' => match (true) {
            $data['mode'] !== 'move' => 'svcs',
            $data['by'] === 'admin'  => "adm_bk:{$data['id']}",
            default                  => "my:{$data['id']}",
        }]];

        $head = $data['mode'] === 'move' ? "🔄 Hozirgi vaqt: {$data['old']}" : "✂️ {$this->serviceText($data)}";
        $text = $buttons === []
            ? "Yaqin kunlarda bo'sh vaqt qolmagan."
            : "🗓 <b>Kunni tanlang</b>\nYonida nechta bo'sh vaqt borligi yozilgan.";
        return ["{$head}\n\n{$text}", ['inline_keyboard' => $rows]];
    }

    private function timesView(array $data, string $date): array
    {
        $buttons = [];
        foreach ($this->startTimes($date, $data['minutes'], $data['id'] ?? 0) as $time => $free) {
            $buttons[] = $free
                ? ['text' => "🟢 {$time}", 'callback_data' => "time:{$date} {$time}"]
                : ['text' => "🔴 {$time}", 'callback_data' => 'busy'];
        }
        $rows   = array_chunk($buttons, 4);
        $rows[] = [['text' => '⬅️ Kunlar', 'callback_data' => 'days']];

        return [
            "🗓 <b>{$this->schedule->nearLabel($date)}</b>\n✂️ {$this->e($data['service'])}, {$this->duration($data['minutes'])}\n\n"
            . ($buttons === [] ? "Bu kunda vaqt qolmagan." : "🟢 bo'sh   🔴 band"),
            ['inline_keyboard' => $rows],
        ];
    }

    private function sendMyBookings(int $chatId, int $userId): void
    {
        $bookings = $this->db->upcoming($userId, $this->nowString());
        if ($bookings === []) {
            $this->tg->sendMessage($chatId, "Hozircha navbatingiz yo'q. Olish uchun: " . $this->buttonName(self::BTN_BOOK), $this->mainMenu($userId));
            return;
        }
        $this->tg->sendMessage($chatId, "📋 <b>Navbatlaringiz: " . count($bookings) . " ta</b>", $this->mainMenu($userId));
        foreach ($bookings as $b) {
            $this->show($chatId, null, $this->myCard($b));
        }
    }

    /** Mijozning bitta navbati, o'zgartirish va bekor qilish tugmalari bilan */
    private function myCard(array $b): array
    {
        $text = "🗓 <b>{$this->when($b)}</b>\n✂️ {$this->serviceText($b)}";
        if ($b['note']) {
            $text .= "\n✍️ <i>{$this->e($b['note'])}</i>";
        }
        $rows = [];
        if ($this->moveProblem($b) === null) {
            $left   = $this->config['max_changes'] - (int) $b['changes'];
            $text  .= "\n\nVaqtini yana {$left} marta o'zgartira olasiz, faqat navbat kunidan oldin.";
            $rows[] = [['text' => "🔄 Vaqtini o'zgartirish", 'callback_data' => "mv:{$b['id']}"]];
        } else {
            $text .= $b['date'] <= $this->schedule->today()
                ? "\n\nNavbat bugun, vaqtini o'zgartirib bo'lmaydi."
                : "\n\nVaqtini boshqa o'zgartirib bo'lmaydi.";
        }
        $rows[] = [['text' => '❌ Bekor qilish', 'callback_data' => "del:{$b['id']}"]];
        return [$text, ['inline_keyboard' => $rows]];
    }

    /** config'dagi days_off dan: "🗓 Yakshanba odatda dam olish kuni" */
    private function daysOffText(): string
    {
        $names = $this->schedule->weekdayNames($this->config['days_off']);
        return match (count($names)) {
            0       => "🗓 Haftada 7 kun ishlaymiz\n\n",
            1       => "🗓 {$names[0]} odatda dam olish kuni\n\n",
            default => '🗓 ' . implode(', ', $names) . " odatda dam olish kunlari\n\n",
        };
    }

    private function rulesText(): string
    {
        return "ℹ️ Vaqtini faqat navbat kunidan oldin, {$this->config['max_changes']} martagacha o'zgartirish mumkin. "
            . "O'sha kuni faqat bekor qila olasiz.";
    }

    /** Vaqt, xizmat, mijoz va izoh */
    private function summary(array $d): string
    {
        return "🗓 <b>{$this->when($d)}</b>\n"
            . "✂️ {$this->serviceText($d)}\n"
            . "👤 {$this->e($d['name'])}" . (!empty($d['username']) ? " (@{$d['username']})" : '')
            . (!empty($d['phone']) ? "\n📱 {$this->e($d['phone'])}" : '')
            . (!empty($d['note']) ? "\n✍️ <i>{$this->e($d['note'])}</i>" : '');
    }

    // =====================================================================
    //  Bo'sh vaqtlar
    // =====================================================================

    /** Kun ochiqmi: avval usta belgilagani, bo'lmasa haftalik jadval */
    private function isOpen(string $date): bool
    {
        return in_array($date, $this->schedule->dates(), true)
            && ($this->db->dayOverride($date) ?? $this->schedule->isWorkday($date));
    }

    private function openDates(): array
    {
        return array_values(array_filter($this->schedule->dates(), fn($d) => $this->isOpen($d)));
    }

    private function bookable(string $date, string $time, int $minutes, int $exceptId = 0): bool
    {
        return $this->isOpen($date)
            && in_array($time, $this->schedule->cells(), true)
            && $this->schedule->fits($time, $minutes)
            && !$this->schedule->isPast($date, $time)
            && $this->db->isFree($date, $time, $minutes, $exceptId);
    }

    /** Boshlanish vaqtlari: ['10:00' => true (bo'sh), '10:30' => false (band)] */
    private function startTimes(string $date, int $minutes, int $exceptId = 0): array
    {
        $times = [];
        foreach ($this->schedule->cells() as $time) {
            if ($this->schedule->fits($time, $minutes) && !$this->schedule->isPast($date, $time)) {
                $times[$time] = $this->db->isFree($date, $time, $minutes, $exceptId);
            }
        }
        return $times;
    }

    // =====================================================================
    //  Yordamchi funksiyalar
    // =====================================================================

    private function mainMenu(int $userId): array
    {
        if ($this->pageMode()) {
            return $this->openButton();
        }
        $rows = [
            [['text' => self::BTN_BOOK]],
            [['text' => self::BTN_MY], ['text' => self::BTN_INFO]],
        ];
        return [
            'keyboard'        => $this->isAdmin($userId) ? array_merge($this->adminMenuRows(), $rows) : $rows,
            'resize_keyboard' => true,
        ];
    }

    private function homeKeyboard(): array
    {
        return ['keyboard' => [[['text' => self::BTN_HOME]]], 'resize_keyboard' => true];
    }

    private function phoneKeyboard(): array
    {
        return [
            'keyboard'        => [[['text' => '📱 Raqamni yuborish', 'request_contact' => true]], [['text' => self::BTN_HOME]]],
            'resize_keyboard' => true,
        ];
    }

    private function cleanName(string $text): ?string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        $ok   = mb_strlen($name) >= 2 && mb_strlen($name) <= 40 && !str_starts_with($name, '/') && preg_match('/\p{L}{2}/u', $name);
        return $ok ? $name : null;
    }

    /** Raqamni bir xil ko'rinishga keltiradi: +998901234567. Noto'g'ri bo'lsa null. */
    public function normalizePhone(string $raw, bool $fromContact = false): ?string
    {
        $digits = preg_replace('/\D/', '', $raw);
        if (strlen($digits) === 9) {
            $digits = '998' . $digits;
        }
        if (preg_match('/^998\d{9}$/', $digits)) {
            return '+' . $digits;
        }
        // Chet el raqami: + bilan yozilgan yoki kontakt orqali kelgan
        if (preg_match('/^\d{10,15}$/', $digits) && ($fromContact || str_starts_with(trim($raw), '+'))) {
            return '+' . $digits;
        }
        return null;
    }

    /** 'Bugun, 21-dekabr, 10:00–11:00' */
    private function when(array $b): string
    {
        return $this->schedule->nearLabel($b['date']) . ', ' . $this->schedule->range($b['time'], (int) $b['minutes']);
    }

    private function serviceText(array $b): string
    {
        return $this->e($b['service']) . (isset($b['price']) ? ', ' . $this->price((int) $b['price']) : '')
            . (!empty($b['discount']) ? ' 🎁' : '');
    }

    /** 30000 → "30 000 so'm" */
    private function price(int $amount): string
    {
        return number_format($amount, 0, '', ' ') . " so'm";
    }

    /** 90 → "1 soat 30 daqiqa" */
    private function duration(int $minutes): string
    {
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;
        return trim(($h ? "{$h} soat" : '') . ($m ? " {$m} daqiqa" : ''));
    }

    /** config'dagi admin_id: bitta yoki vergul bilan bir nechta */
    private function adminIds(): array
    {
        return array_values(array_filter(array_map('intval', explode(',', (string) $this->config['admin_id']))));
    }

    private function isAdmin(int $userId): bool
    {
        return in_array($userId, $this->adminIds(), true);
    }

    private function notifyAdmins(string $text): void
    {
        foreach ($this->adminIds() as $id) {
            $this->tg->sendMessage($id, $text, $this->openButton('mine'));
        }
    }

    private function nowString(): string
    {
        return $this->schedule->now()->format('Y-m-d H:i');
    }

    /** Begona matnni HTML uchun xavfsiz qiladi */
    private function e(?string $text): string
    {
        return htmlspecialchars((string) $text, ENT_NOQUOTES);
    }
}
