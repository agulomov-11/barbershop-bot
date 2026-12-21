<?php

/**
 * Sahifaning so'rovlari (api.php orqali keladi). BookingBot ichida ishlaydi, qoidalar chatdagi bilan bir xil.
 * $user imzosi tekshirilgan Telegram foydalanuvchisi. Mijoz faqat o'z navbatlarini oladi, usta hammasini.
 */
trait PageApi
{
    public function page(array $user, array $in): array
    {
        $userId = (int) $user['id'];
        $error  = match ($in['action'] ?? '') {
            'load'   => null,
            'book'   => $this->isAdmin($userId) ? $this->pageAddClient($in) : $this->pageBook($user, $in),
            'move'   => $this->pageMove($userId, $in),
            'cancel' => $this->pageCancel($userId, $in),
            default  => "Noma'lum so'rov",
        };
        return ['ok' => $error === null, 'error' => $error] + $this->pageState($userId);
    }

    private function pageState(int $userId): array
    {
        $state = $this->pageData($this->dayMasks()) + [
            'b'     => $this->ownBookings($userId),
            'me'    => $this->db->client($userId),
            'x'     => $this->config['max_active_bookings'],
            'phone' => $this->config['shop_phone'],
            'admin' => $this->isAdmin($userId),
        ];
        if ($state['admin']) {
            $state['b']   = [];
            $state['me']  = null; // usta boshqa odamni yozadi, forma bo'sh tursin
            $state['all'] = array_map(fn($b) => [
                'date'    => $b['date'],
                'time'    => $b['time'],
                'minutes' => (int) $b['minutes'],
                'service' => $b['service'],
                'name'    => $b['name'],
                'phone'   => $b['phone'],
                'note'    => $b['note'],
                'coming'  => (bool) $b['coming'],
                'past'    => $this->schedule->isPast($b['date'], $b['time']),
            ], $this->db->bookingsFrom($this->schedule->today()));
        }
        return $state;
    }

    /** Formadagi ma'lumot. Xato bo'lsa matn, bo'lmasa navbat ma'lumoti qaytadi. */
    private function pageForm(array $in, bool $phoneRequired): array|string
    {
        $text    = fn(string $key) => is_string($in[$key] ?? null) ? trim($in[$key]) : '';
        $service = is_int($in['svc'] ?? null) ? ($this->config['services'][$in['svc']] ?? null) : null;
        if ($service === null || !$this->bookable($text('date'), $text('time'), $service['minutes'])) {
            return "Bu vaqt endi bo'sh emas. Boshqasini tanlang.";
        }
        $name = $this->cleanName($text('name'));
        if ($name === null) {
            return "Ismni harflar bilan yozing.";
        }
        $phone = $text('phone') === '' && !$phoneRequired ? '' : $this->normalizePhone($text('phone'));
        if ($phone === null) {
            return "Telefon raqam to'liq emas. Masalan: 90 123 45 67";
        }
        if (mb_strlen($text('note')) > self::NOTE_MAX) {
            return "Izoh uzun bo'lib ketdi.";
        }
        return [
            'name' => $name, 'phone' => $phone, 'note' => $text('note') ?: null,
            'service' => $service['name'], 'price' => $service['price'], 'minutes' => $service['minutes'],
            'date' => $text('date'), 'time' => $text('time'),
        ];
    }

    private function pageBook(array $user, array $in): ?string
    {
        $userId = (int) $user['id'];
        if ($this->limitReached($userId)) {
            return "Sizda {$this->config['max_active_bookings']} ta navbat bor, bundan ko'p olib bo'lmaydi.";
        }
        $b = $this->pageForm($in, true);
        if (is_string($b)) {
            return $b;
        }
        $b += ['user_id' => $userId, 'username' => is_string($user['username'] ?? null) ? $user['username'] : null];
        if ($this->db->addBooking($b + $this->reminderFlags($b['date'], $b['time'])) === null) {
            return "Bu vaqt band bo'lib qoldi. Boshqasini tanlang.";
        }
        $this->db->saveClient($userId, $b['name'], $b['phone']);
        $this->sendBooked($userId, $b);
        return null;
    }

    /** Usta sahifadan telefon qilgan yoki o'zi kelgan mijozni yozadi */
    private function pageAddClient(array $in): ?string
    {
        $b = $this->pageForm($in, false);
        if (is_string($b)) {
            return $b;
        }
        return $this->db->addBooking($b + ['user_id' => 0]) === null ? "Bu vaqt band bo'lib qoldi. Boshqasini tanlang." : null;
    }

    /** O'zining kelgusi faol navbati, boshqa holatda null */
    private function pageOwn(int $userId, array $in): ?array
    {
        $b = is_int($in['id'] ?? null) ? $this->db->booking($in['id']) : null;
        return $b !== null && (int) $b['user_id'] === $userId && $b['status'] === 'active'
            && !$this->schedule->isPast($b['date'], $b['time']) ? $b : null;
    }

    private function pageMove(int $userId, array $in): ?string
    {
        $b = $this->pageOwn($userId, $in);
        if ($b === null) {
            return "Bu navbat topilmadi.";
        }
        $problem = $this->moveProblem($b);
        if ($problem !== null) {
            return $problem;
        }
        $date = is_string($in['date'] ?? null) ? $in['date'] : '';
        $time = is_string($in['time'] ?? null) ? $in['time'] : '';
        if ($date === $b['date'] && $time === $b['time']) {
            return "Bu navbatning hozirgi vaqti. Boshqasini tanlang.";
        }
        if (!$this->bookable($date, $time, (int) $b['minutes'], (int) $b['id'])) {
            return "Bu vaqt endi bo'sh emas. Boshqasini tanlang.";
        }
        $flags = $this->reminderFlags($date, $time);
        if (!$this->db->moveBooking((int) $b['id'], $date, $time, true, $flags['day_reminded'], $flags['reminded'])) {
            return "Bu vaqt band bo'lib qoldi. Eski navbatingiz joyida.";
        }
        $new = $this->db->booking((int) $b['id']);
        $this->tg->sendMessage($userId, "✅ <b>Navbat vaqti o'zgardi</b>\n\nEski: {$this->when($b)}\nYangi: <b>{$this->when($new)}</b>");
        $this->notifyMoved($new, $this->when($b));
        return null;
    }

    private function pageCancel(int $userId, array $in): ?string
    {
        $b = $this->pageOwn($userId, $in);
        if ($b === null || !$this->db->cancelBooking((int) $b['id'], 'client')) {
            return "Bu navbat topilmadi.";
        }
        $this->tg->sendMessage($userId, "❌ <b>Navbat bekor qilindi</b>\n\n🗓 {$this->when($b)}");
        $this->notifyCancelled($b);
        return null;
    }
}
