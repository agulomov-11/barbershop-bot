<?php

/**
 * Sahifaning so'rovlari (api.php orqali keladi). BookingBot ichida ishlaydi, qoidalar chatdagi bilan bir xil.
 * $user imzosi tekshirilgan Telegram foydalanuvchisi. Mijoz faqat o'z navbatlarini oladi, usta hammasini.
 */
trait PageApi
{
    /** Amal natijasi, javobga qo'shiladi: 'info' matni yoki 'calls' qo'ng'iroq ro'yxati */
    private array $pageExtra = [];

    public function page(array $user, array $in): array
    {
        $userId = (int) $user['id'];
        $action = is_string($in['action'] ?? null) ? $in['action'] : '';
        $this->pageExtra = [];
        $error = match (true) {
            $action === 'load'         => null,
            $this->isAdmin($userId)    => $this->pageAdmin($action, $in),
            $action === 'book'         => $this->pageBook($user, $in),
            $action === 'move'         => $this->pageMove($userId, $in),
            $action === 'cancel'       => $this->pageCancel($userId, $in),
            $action === 'coming'       => $this->pageComing($userId, $in),
            $action === 'wait'         => $this->pageWait($userId, $in),
            $action === 'unwait'       => $this->pageUnwait($userId, $in),
            default                    => "Noma'lum so'rov",
        };
        return ['ok' => $error === null, 'error' => $error] + $this->pageExtra + $this->pageState($userId);
    }

    /** Usta amallari. Bu yerga faqat admin_id dagi odam keladi. */
    private function pageAdmin(string $action, array $in): ?string
    {
        switch ($action) {
            case 'book':
                return $this->pageAddClient($in);
            case 'visit':
                return $this->pageVisit($in);
            case 'broadcast':
                return $this->pageBroadcast($in);
            case 'photodel':
                return is_int($in['id'] ?? null) && $this->deletePhoto($in['id']) ? null : "Bu rasm topilmadi.";
        }

        if ($action === 'move' || $action === 'cancel') {
            $b = is_int($in['id'] ?? null) ? $this->db->booking($in['id']) : null;
            if ($b === null || $b['status'] !== 'active' || $this->schedule->isPast($b['date'], $b['time'])) {
                return "Bu navbat topilmadi.";
            }
            if ($action === 'move') {
                return $this->pageMoveTo($b, $in, false);
            }
            if (!$this->db->cancelBooking((int) $b['id'], 'admin')) {
                return "Bu navbat topilmadi.";
            }
            $this->pageExtra = ['info' => $this->tellClient($b, $this->cancelledByShop($b))];
            return null;
        }

        $date = is_string($in['date'] ?? null) ? $in['date'] : '';
        if (!in_array($date, $this->schedule->dates(), true)) {
            return "Bu kun ro'yxatda yo'q.";
        }
        switch ($action) {
            case 'slot': // 'closed' aniq aytiladi, shunda ikki marta bosilsa ham natija bir xil
                $time = is_string($in['time'] ?? null) ? $in['time'] : '';
                if (!in_array($time, $this->schedule->cells(), true)) {
                    return "Bu vaqt jadvalda yo'q.";
                }
                $closed = $this->covering($this->db->blocks($date), $time) !== null;
                if ($closed === (bool) ($in['closed'] ?? false)) {
                    return null;
                }
                [$text, $failed] = $this->toggleSlot($date, $time);
                return $failed ? $text : null;
            case 'open':
                $this->db->setDay($date, true);
                return null;
            case 'close': // mijozlar bo'lsa, ular joyida qoladi
                $this->db->setDay($date, false);
                return null;
            case 'closeall':
                $this->pageExtra = ['calls' => array_map(fn($r) => [
                    'time' => $r[0]['time'], 'name' => $r[0]['name'], 'phone' => $r[0]['phone'], 'sent' => $r[1],
                ], $this->cancelDay($date))];
                return null;
        }
        return "Noma'lum so'rov";
    }

    private function pageState(int $userId): array
    {
        $state = $this->pageData($this->dayMasks()) + [
            'b'     => $this->ownBookings($userId),
            'me'    => $this->db->client($userId),
            'x'     => $this->config['max_active_bookings'],
            'phone' => $this->config['shop_phone'],
            'place' => $this->config['address'],
            'map'   => empty($this->config['location']['lat']) ? null : $this->config['location'],
            'rules' => [
                'changes' => $this->config['max_changes'],
                'late'    => $this->config['late_cancel_hours'],
            ],
            'admin' => $this->isAdmin($userId),
            'g'     => $this->pageGallery(),
        ];
        if ($state['admin']) {
            $missed       = $this->db->noShowCounts();
            $state['rep'] = $this->report();
            $state['aud'] = count($this->db->audience($this->adminIds()));
            $state['out'] = $this->db->outboxLeft();
            $state['b']   = [];
            $state['me']  = null; // usta boshqa odamni yozadi, forma bo'sh tursin
            $state['w']   = $this->pageWork();
            $state['all'] = array_map(fn($b) => [
                'id'      => (int) $b['id'],
                'date'    => $b['date'],
                'time'    => $b['time'],
                'minutes' => (int) $b['minutes'],
                'service' => $b['service'],
                'name'    => $b['name'],
                'phone'   => $b['phone'],
                'note'    => $b['note'],
                'coming'  => (bool) $b['coming'],
                'past'    => $this->schedule->isPast($b['date'], $b['time']),
                'price'   => $b['price'] === null ? null : (int) $b['price'],
                'gift'    => (bool) $b['discount'],
                'noshow'  => $b['visit'] === 'noshow',
                'rating'  => $b['rating'] === null ? null : (int) $b['rating'],
                'missed'  => $this->noShowsBefore($b, $missed),
            ], $this->db->bookingsFrom($this->schedule->now()->modify('-' . self::VISIT_DAYS . ' days')->format('Y-m-d')));
        } else {
            $state['loy'] = $this->loyaltyState($userId);
            $state['wl']  = $this->db->waitingDates($userId);
        }
        return $state;
    }

    /** Ish jadvali, 7 kun: open va har yarim soat: '-' o'tgan, 'c' mijoz, 'x' yopilgan, '1' bo'sh */
    private function pageWork(): array
    {
        $work = [];
        foreach ($this->schedule->dates() as $date) {
            $bookings    = $this->db->dayBookings($date);
            $blocks      = $this->db->blocks($date);
            $work[$date] = [
                'open'  => $this->isOpen($date),
                'cells' => implode('', array_map(fn($t) => match (true) {
                    $this->schedule->isPast($date, $t)          => '-',
                    $this->covering($bookings, $t) !== null     => 'c',
                    $this->covering($blocks, $t) !== null       => 'x',
                    default                                     => '1',
                }, $this->schedule->cells())),
            ];
        }
        return $work;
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
        $id = $this->db->addBooking($b + $this->reminderFlags($b['date'], $b['time']), $this->config['max_active_bookings'], $this->nowString(), $this->loyaltyRule());
        if ($id === 0) {
            return "Sizda {$this->config['max_active_bookings']} ta navbat bor, bundan ko'p olib bo'lmaydi.";
        }
        if ($id === null) {
            return "Bu vaqt band bo'lib qoldi. Boshqasini tanlang.";
        }
        $this->db->saveClient($userId, $b['name'], $b['phone']);
        $this->db->unwait($userId, $b['date']);
        $this->sendBooked($userId, $this->db->booking($id));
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
        return $this->moveProblem($b) ?? $this->pageMoveTo($b, $in, true);
    }

    private function pageMoveTo(array $b, array $in, bool $byClient): ?string
    {
        $date = is_string($in['date'] ?? null) ? $in['date'] : '';
        $time = is_string($in['time'] ?? null) ? $in['time'] : '';
        if ($date === $b['date'] && $time === $b['time']) {
            return "Bu navbatning hozirgi vaqti. Boshqasini tanlang.";
        }
        if (!$this->bookable($date, $time, (int) $b['minutes'], (int) $b['id'])) {
            return "Bu vaqt endi bo'sh emas. Boshqasini tanlang.";
        }
        $flags = $this->reminderFlags($date, $time);
        if (!$this->db->moveBooking((int) $b['id'], $date, $time, $byClient, $flags['day_reminded'], $flags['reminded'], $this->config['max_changes'])) {
            $fresh = $this->db->booking((int) $b['id']); // shu orada chatdan o'zgartirilgan bo'lishi mumkin
            if ($fresh === null || $fresh['status'] !== 'active') {
                return "Bu navbat bekor qilingan.";
            }
            return ($byClient ? $this->moveProblem($fresh) : null) ?? "Bu vaqt band bo'lib qoldi. Eski navbat joyida.";
        }
        $new = $this->db->booking((int) $b['id']);
        if (!$byClient) {
            $this->pageExtra = ['info' => $this->tellClient($new, $this->movedByShop($new, $this->when($b)))];
            return null;
        }
        $this->tg->sendMessage((int) $b['user_id'], "✅ <b>Navbat vaqti o'zgardi</b>\n\nEski: {$this->when($b)}\nYangi: <b>{$this->when($new)}</b>");
        $this->notifyMoved($new, $this->when($b));
        return null;
    }

    private function pageComing(int $userId, array $in): ?string
    {
        $b = $this->pageOwn($userId, $in);
        if ($b === null) {
            return "Bu navbat topilmadi.";
        }
        $this->db->markComing((int) $b['id']);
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
