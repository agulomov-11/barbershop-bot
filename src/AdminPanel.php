<?php

/**
 * Usta paneli: ro'yxatlar, ish jadvali, mijoz qo'shish.
 * BookingBot ichida ishlaydi. Bu tugmalar faqat config'dagi admin_id larga ko'rinadi.
 */
trait AdminPanel
{
    private function adminMenuRows(): array
    {
        return [
            [['text' => self::BTN_ALL]],
            [['text' => self::BTN_TODAY], ['text' => self::BTN_TOMORROW]],
            [['text' => self::BTN_ADD], ['text' => self::BTN_MANAGE]],
        ];
    }

    /** Usta tugmasi bo'lsa, bajaradi va true qaytaradi */
    private function handleAdminMessage(int $chatId, int $userId, string $text): bool
    {
        if (!in_array($text, [self::BTN_ALL, self::BTN_TODAY, self::BTN_TOMORROW, self::BTN_ADD, self::BTN_MANAGE], true)) {
            return false;
        }
        $this->db->clearState($userId);

        switch ($text) {
            case self::BTN_ALL:
                $this->sendAllBookings($chatId);
                break;
            case self::BTN_TODAY:
                $this->sendDay($chatId, $this->schedule->today());
                break;
            case self::BTN_TOMORROW:
                $this->sendDay($chatId, $this->schedule->tomorrow());
                break;
            case self::BTN_MANAGE:
                $this->show($chatId, null, $this->adminDaysView());
                break;
            case self::BTN_ADD:
                $this->db->setState($userId, 'pick', ['mode' => 'admin']);
                [$msg, $kb] = $this->servicesView();
                $this->show($chatId, null, ["➕ <b>Yangi mijoz</b>\n\n{$msg}", $kb]);
                break;
        }
        return true;
    }

    // ---------- Ro'yxatlar ----------

    /** Bugundan boshlab hamma navbat: kunlar tartibida, har kun vaqt tartibida */
    private function sendAllBookings(int $chatId): void
    {
        $days = [];
        foreach ($this->db->bookingsFrom($this->schedule->today()) as $b) {
            $days[$b['date']][] = $b;
        }
        if ($days === []) {
            $this->tg->sendMessage($chatId, "📒 Hozircha navbat yo'q.");
            return;
        }

        $lines = [];
        foreach ($days as $date => $bookings) {
            foreach ($bookings as $i => $b) {
                $head    = $i === 0 ? "\n\n<b>{$this->schedule->nearLabel($date)}</b> · " . count($bookings) . " ta" : '';
                $lines[] = $head . $this->adminLine($b);
            }
        }
        foreach ($this->split("📒 <b>Barcha navbatlar: " . count($lines) . " ta</b>", $lines) as $text) {
            $this->tg->sendMessage($chatId, $text);
        }
    }

    private function sendDay(int $chatId, string $date): void
    {
        $messages = $this->dayListMessages($date);
        $last     = count($messages) - 1;
        foreach ($messages as $i => $text) {
            $kb = $i === $last
                ? ['inline_keyboard' => [[['text' => '🛠 Shu kunni boshqarish', 'callback_data' => "adm_day:{$date}"]]]]
                : null;
            $this->tg->sendMessage($chatId, $text, $kb);
        }
    }

    /** Bir kunlik ro'yxat. Uzun bo'lsa, bir nechta xabarga bo'linadi. */
    private function dayListMessages(string $date): array
    {
        $bookings = $this->db->dayBookings($date);
        $head     = "🗓 <b>{$this->schedule->nearLabel($date)}</b>" . ($this->isOpen($date) ? '' : ' · 🔒 yopiq');
        if ($bookings === []) {
            return ["{$head}\n\nNavbat yo'q."];
        }
        $sum   = array_sum(array_column($bookings, 'price'));
        $head .= "\n" . count($bookings) . " ta mijoz" . ($sum > 0 ? ", jami {$this->price($sum)}" : '') . "\n";
        return $this->split($head, array_map(fn($b) => $this->adminLine($b, true), $bookings));
    }

    /** Qatorlarni Telegram xabariga sig'adigan bo'laklarga yig'adi */
    private function split(string $head, array $lines): array
    {
        $messages = [];
        $text     = $head;
        foreach ($lines as $line) {
            if (mb_strlen($text . $line) > self::MESSAGE_MAX) {
                $messages[] = $text;
                $text       = "<b>Davomi</b>\n";
            }
            $text .= $line;
        }
        $messages[] = $text;
        return $messages;
    }

    private function adminLine(array $b, bool $withNote = false): string
    {
        $done = $this->schedule->isPast($b['date'], $b['time']) ? '✔️ ' : '';
        return "\n{$done}<b>{$this->schedule->range($b['time'], (int) $b['minutes'])}</b> {$this->e($b['name'])}, {$this->e($b['service'])}"
            . ($b['coming'] ? ' 👍' : '')
            . ($b['phone'] !== '' ? "\n     📱 {$this->e($b['phone'])}" : '')
            . ($withNote && $b['note'] ? "\n     ✍️ <i>{$this->e($b['note'])}</i>" : '');
    }

    // ---------- Xabar ostidagi tugmalar ----------

    private function handleAdminCallback(array $cb, int $chatId, int $messageId, int $userId, string $action, string $value): void
    {
        $this->db->clearState($userId);

        if (in_array($action, ['adm_bk', 'adm_mv', 'adm_del', 'adm_delyes'], true)) {
            $this->handleAdminBooking($cb, $chatId, $messageId, $userId, $action, (int) $value);
            return;
        }
        if ($action === 'adm_galdel') {
            $gone = $this->deletePhoto((int) $value);
            $this->tg->answerCallback($cb['id'], $gone ? "Rasm olib tashlandi" : "Bu rasm allaqachon yo'q");
            $this->tg->editMessage($chatId, $messageId, "🗑 Rasm galereyadan olib tashlandi.");
            return;
        }
        if ($action === 'adm_days') {
            $this->tg->answerCallback($cb['id']);
            $this->show($chatId, $messageId, $this->adminDaysView());
            return;
        }

        [$date, $time] = array_pad(explode(' ', $value, 2), 2, '');
        if (!in_array($date, $this->schedule->dates(), true)) {
            $this->tg->answerCallback($cb['id'], "Bu kun ro'yxatda yo'q", true);
            $this->show($chatId, $messageId, $this->adminDaysView());
            return;
        }

        switch ($action) {
            case 'adm_slot': // bo'sh vaqt yopiladi, yopilgani ochiladi
                [$text, $alert] = $this->toggleSlot($date, $time);
                $this->tg->answerCallback($cb['id'], $text, $alert);
                break;

            case 'adm_open':
                $this->db->setDay($date, true);
                $this->tg->answerCallback($cb['id'], "🟢 Kun ochildi, mijozlar yozila oladi");
                break;

            case 'adm_close':
                $clients = count($this->futureBookings($date));
                if ($clients > 0) { // mijoz bor: qanday yopishni so'raymiz
                    $this->tg->answerCallback($cb['id']);
                    $this->show($chatId, $messageId, [
                        "🔒 <b>{$this->schedule->nearLabel($date)}</b>\n\nBu kunga {$clients} ta mijoz yozilgan. Qanday yopamiz?\n\n"
                        . "<b>Bekor qilib yopish:</b> bot hammaga xabar yuboradi va sizga qo'ng'iroq uchun raqamlarni beradi.\n"
                        . "<b>Mijozlar qolsin:</b> yozilganlar keladi, yangi mijoz yozila olmaydi.",
                        ['inline_keyboard' => [
                            [['text' => '❌ Bekor qilib yopish', 'callback_data' => "adm_closeall:{$date}"]],
                            [['text' => '👥 Mijozlar qolsin', 'callback_data' => "adm_closekeep:{$date}"]],
                            [['text' => '⬅️ Yopmayman', 'callback_data' => "adm_day:{$date}"]],
                        ]],
                    ]);
                    return;
                }
                $this->db->setDay($date, false);
                $this->tg->answerCallback($cb['id'], "🔒 Kun yopildi");
                break;

            case 'adm_closekeep':
                $this->db->setDay($date, false);
                $this->tg->answerCallback($cb['id'], "🔒 Kun yopildi, yozilgan mijozlar qoldi", true);
                break;

            case 'adm_closeall':
                $this->tg->answerCallback($cb['id'], "🔒 Kun yopildi");
                $this->show($chatId, $messageId, $this->closeDayAndTell($chatId, $date));
                return;

            default:
                $this->tg->answerCallback($cb['id']);
        }
        $this->show($chatId, $messageId, $this->adminDayView($date));
    }

    /** Bitta navbat: ko'rish, vaqtini o'zgartirish, bekor qilish */
    private function handleAdminBooking(array $cb, int $chatId, int $messageId, int $userId, string $action, int $id): void
    {
        $b = $this->db->booking($id);
        if ($b === null || $b['status'] !== 'active') {
            $this->tg->answerCallback($cb['id'], "Bu navbat bekor qilingan", true);
            $this->show($chatId, $messageId, $this->adminDaysView());
            return;
        }
        $this->tg->answerCallback($cb['id']);

        switch ($action) {
            case 'adm_bk':
                $this->show($chatId, $messageId, $this->adminCard($b));
                break;

            case 'adm_mv':
                $data = $this->moveData($b, 'admin');
                $this->db->setState($userId, 'pick', $data);
                $this->show($chatId, $messageId, $this->daysView($data));
                break;

            case 'adm_del':
                $this->show($chatId, $messageId, [
                    "<b>Navbat bekor qilinsinmi?</b>\n\n{$this->summary($b)}\n\n"
                    . ((int) $b['user_id'] > 0 ? "Mijozga bot xabar yuboradi." : "Bu mijozni o'zingiz qo'shgansiz, unga o'zingiz ayting."),
                    ['inline_keyboard' => [
                        [['text' => '👍 Navbat qolsin', 'callback_data' => "adm_bk:{$id}"]],
                        [['text' => '❌ Ha, bekor qilinsin', 'callback_data' => "adm_delyes:{$id}"]],
                    ]],
                ]);
                break;

            case 'adm_delyes':
                if (!$this->db->cancelBooking($id, 'admin')) { // shu orada mijoz o'zi bekor qilgan
                    $this->show($chatId, $messageId, [
                        "Bu navbat allaqachon bekor qilingan.\n\n{$this->summary($b)}",
                        ['inline_keyboard' => [[['text' => '⬅️ Shu kun', 'callback_data' => "adm_day:{$b['date']}"]]]],
                    ]);
                    break;
                }
                $sent = $this->tellClient($b, $this->cancelledByShop($b));
                $this->show($chatId, $messageId, [
                    "❌ <b>Navbat bekor qilindi</b>\n{$sent}\n\n{$this->summary($b)}",
                    ['inline_keyboard' => [[['text' => '⬅️ Shu kun', 'callback_data' => "adm_day:{$b['date']}"]]]],
                ]);
                break;
        }
    }

    /** @return array{string, bool} javob matni va u ogohlantirishmi */
    private function toggleSlot(string $date, string $time): array
    {
        if (!in_array($time, $this->schedule->cells(), true) || $this->schedule->isPast($date, $time)) {
            return ["Bu vaqt o'tib ketgan", true];
        }
        $block = $this->covering($this->db->blocks($date), $time);
        if ($block !== null) {
            $this->db->unblock($date, $block['time']);
            return ["🟢 {$block['time']} ochildi", false];
        }
        return $this->db->block($date, $time, $this->schedule->step())
            ? ["🔒 {$time} yopildi", false]
            : ["Bu vaqtga mijoz yozilgan", true];
    }

    /** Kunni yopadi, mijozlarga yozadi, ustaga qo'ng'iroq ro'yxatini beradi */
    private function closeDayAndTell(int $chatId, string $date): array
    {
        $lines = [];
        foreach ($this->cancelDay($date) as [$b, $sent]) {
            $lines[] = "\n<b>{$b['time']}</b> {$this->e($b['name'])}\n     📱 "
                . ($b['phone'] !== '' ? $this->e($b['phone']) : "raqami yo'q") . "\n     {$sent}\n";
        }
        foreach ($this->split("📞 <b>Qo'ng'iroq qilib chiqing</b>\n{$this->schedule->nearLabel($date)}, " . count($lines) . " ta mijoz\n", $lines) as $text) {
            $this->tg->sendMessage($chatId, $text);
        }
        return $this->adminDayView($date);
    }

    /** Kunni yopib, kelgusi navbatlarni bekor qiladi. @return array [[navbat, xabar natijasi], ...] */
    private function cancelDay(string $date): array
    {
        $this->db->setDay($date, false);
        $result = [];
        foreach ($this->futureBookings($date) as $b) {
            if ($this->db->cancelBooking((int) $b['id'], 'admin')) { // mijoz o'zi bekor qilgan bo'lsa, xabar bormaydi
                $result[] = [$b, $this->tellClient($b, $this->cancelledByShop($b))];
            }
        }
        return $result;
    }

    private function cancelledByShop(array $b): string
    {
        return "😔 <b>Kechirasiz, navbatingiz bekor qilindi</b>\n\nUsta bu vaqtda ishlay olmaydi:\n🗓 {$this->when($b)}\n\n"
            . "Boshqa vaqtga yozilish: " . $this->buttonName(self::BTN_BOOK) . "\n📞 {$this->e($this->config['shop_phone'])}";
    }

    /** Mijozga yozadi va ustaga natijasini aytadi */
    private function tellClient(array $b, string $text): string
    {
        if ((int) $b['user_id'] === 0) {
            return "📵 Botda yo'q, o'zingiz ayting";
        }
        $result = $this->tg->sendMessage((int) $b['user_id'], $text, $this->openButton('mine'));
        return !empty($result['ok']) ? "✅ Mijozga xabar bordi" : "⚠️ Xabar bormadi, qo'ng'iroq qiling";
    }

    // ---------- Ish jadvali ----------

    private function futureBookings(string $date): array
    {
        return array_values(array_filter($this->db->dayBookings($date), fn($b) => !$this->schedule->isPast($b['date'], $b['time'])));
    }

    /** Shu yarim soatni egallab turgan qator (navbat yoki yopilgan vaqt) */
    private function covering(array $rows, string $time): ?array
    {
        $cell = Schedule::toMinutes($time);
        foreach ($rows as $row) {
            $start = Schedule::toMinutes($row['time']);
            if ($start < $cell + $this->schedule->step() && $start + (int) $row['minutes'] > $cell) {
                return $row;
            }
        }
        return null;
    }

    private function adminDaysView(): array
    {
        $rows = [];
        foreach ($this->schedule->dates() as $date) {
            $clients = count($this->futureBookings($date));
            $free    = count(array_filter($this->startTimes($date, $this->schedule->step())));
            $status  = $this->isOpen($date) ? "🟢 {$free}" : '🔒 yopiq';
            $rows[]  = [['text' => "{$this->schedule->shortLabel($date)} · 👤 {$clients} · {$status}", 'callback_data' => "adm_day:{$date}"]];
        }
        return [
            "🛠 <b>Ish jadvali</b>\n\n👤 mijozlar soni\n🟢 bo'sh yarim soatlar soni\n\nYakshanba ishlasangiz, o'sha kunni bosib oching.",
            ['inline_keyboard' => $rows],
        ];
    }

    private function adminDayView(string $date): array
    {
        $open     = $this->isOpen($date);
        $bookings = $this->db->dayBookings($date);
        $blocks   = $this->db->blocks($date);
        $buttons  = [];

        foreach ($this->schedule->cells() as $time) {
            if ($this->schedule->isPast($date, $time)) {
                continue;
            }
            $b = $this->covering($bookings, $time);
            if ($b !== null) {
                $buttons[] = ['text' => "👤 {$time}", 'callback_data' => "adm_bk:{$b['id']}"];
            } elseif ($open) {
                $icon      = $this->covering($blocks, $time) !== null ? '🔒' : '🟢';
                $buttons[] = ['text' => "{$icon} {$time}", 'callback_data' => "adm_slot:{$date} {$time}"];
            }
        }
        $rows   = array_chunk($buttons, 4);
        $rows[] = [$open
            ? ['text' => '🔒 Kunni yopish', 'callback_data' => "adm_close:{$date}"]
            : ['text' => '🟢 Kunni ochish', 'callback_data' => "adm_open:{$date}"]];
        $rows[] = [['text' => '⬅️ Kunlar', 'callback_data' => 'adm_days']];

        $text = $open
            ? "🟢 bo'sh: bossangiz, yopiladi\n🔒 yopiq: bossangiz, ochiladi\n👤 mijoz: bossangiz, ma'lumoti chiqadi"
            : "🔒 Yopiq. Mijozlar bu kunga yozila olmaydi.";
        return ["🛠 <b>{$this->schedule->nearLabel($date)}</b>\n\n{$text}", ['inline_keyboard' => $rows]];
    }

    /** Usta uchun bitta navbat */
    private function adminCard(array $b): array
    {
        $text = $this->summary($b)
            . ($b['coming'] ? "\n👍 Kelishini tasdiqlagan" : '')
            . ((int) $b['changes'] > 0 ? "\n🔄 Vaqtini {$b['changes']} marta o'zgartirgan" : '');
        return [$text, ['inline_keyboard' => [
            [['text' => "🔄 Vaqtini o'zgartirish", 'callback_data' => "adm_mv:{$b['id']}"]],
            [['text' => '❌ Bekor qilish', 'callback_data' => "adm_del:{$b['id']}"]],
            [['text' => '⬅️ Shu kun', 'callback_data' => "adm_day:{$b['date']}"]],
        ]]];
    }

    // ---------- Telefon qilgan yoki o'zi kelgan mijozni qo'shish ----------

    private function askAdminName(int $chatId, int $messageId, int $userId, array $data): void
    {
        $this->db->setState($userId, 'aname', $data);
        $this->tg->editMessage($chatId, $messageId, "➕ <b>{$this->when($data)}</b>\n✂️ {$this->serviceText($data)}");
        $this->tg->sendMessage($chatId, "👤 Mijozning ismini yozing:", $this->homeKeyboard());
    }

    private function receiveAdminName(int $chatId, int $userId, string $text, array $data): void
    {
        $name = $this->cleanName($text);
        if ($name === null) {
            $this->tg->sendMessage($chatId, "Ismni harflar bilan yozing:", $this->homeKeyboard());
            return;
        }
        $this->db->setState($userId, 'aphone', ['name' => $name] + $data);
        $this->tg->sendMessage($chatId, "📱 Mijozning raqamini yozing:", [
            'keyboard'        => [[['text' => self::BTN_NOPHONE]], [['text' => self::BTN_HOME]]],
            'resize_keyboard' => true,
        ]);
    }

    private function receiveAdminPhone(int $chatId, int $userId, array $message, array $data): void
    {
        $text  = trim($message['text'] ?? '');
        $phone = $text === self::BTN_NOPHONE ? '' : $this->normalizePhone($message['contact']['phone_number'] ?? $text, isset($message['contact']));
        if ($phone === null) {
            $this->tg->sendMessage($chatId, "Raqam to'liq emas. Masalan: <code>901234567</code>");
            return;
        }
        $this->db->clearState($userId);

        $id = !$this->isAdmin($userId) || !$this->bookable($data['date'], $data['time'], $data['minutes']) ? null : $this->db->addBooking([
            'user_id' => 0, 'name' => $data['name'], 'phone' => $phone, 'service' => $data['service'],
            'price' => $data['price'], 'minutes' => $data['minutes'], 'date' => $data['date'], 'time' => $data['time'],
        ]);
        $this->tg->sendMessage(
            $chatId,
            $id === null
                ? "Bu vaqt band bo'lib qoldi. «" . self::BTN_ADD . "» orqali boshqa vaqt tanlang."
                : "✅ <b>Mijoz qo'shildi</b>\n\n" . $this->summary($this->db->booking($id)),
            ['keyboard' => $this->adminMenuRows(), 'resize_keyboard' => true]
        );
    }
}
