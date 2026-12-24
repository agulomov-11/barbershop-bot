<?php

/**
 * Ikkinchi bosqich: sodiqlik, «kelmadi» belgisi, baho, hisobot, hammaga xabar, kutish ro'yxati, galereya.
 * BookingBot ichida ishlaydi.
 */
trait Extras
{
    // =====================================================================
    //  Sodiqlik: 5 marta soch oldirsa, 6-si yarim narxda
    // =====================================================================

    /** config'dagi 'loyalty'. Yozilmagan bo'lsa standart qoida, null yozilgan bo'lsa o'chiq. */
    private function loyaltyRule(): ?array
    {
        if (array_key_exists('loyalty', $this->config) && empty($this->config['loyalty'])) {
            return null;
        }
        $rule     = ($this->config['loyalty'] ?? []) + ['paid' => 5, 'percent' => 50, 'services' => ['Soch olish', 'Soch va soqol']];
        $services = array_values(array_intersect((array) $rule['services'], array_column($this->config['services'], 'name')));
        return $services === [] ? null : [
            'paid'     => max(1, (int) $rule['paid']),
            'percent'  => min(100, max(1, (int) $rule['percent'])),
            'services' => $services,
        ];
    }

    /** Sahifa uchun: ['count', 'ready', 'paid', 'percent', 'svc' => xizmat raqamlari] */
    private function loyaltyState(int $userId): ?array
    {
        $rule = $this->loyaltyRule();
        if ($rule === null || $userId <= 0) {
            return null;
        }
        $svc = array_keys(array_filter($this->config['services'], fn($s) => in_array($s['name'], $rule['services'], true)));
        return $this->db->loyalty($userId, $rule['services'], $rule['paid'], $this->nowString())
            + ['paid' => $rule['paid'], 'percent' => $rule['percent'], 'svc' => $svc];
    }

    /** Baho xabari tagidagi bir qator: '🎁 Sodiqlik: 3/5 ...' */
    private function loyaltyLine(int $userId): string
    {
        $l = $this->loyaltyState($userId);
        if ($l === null) {
            return '';
        }
        return $l['ready']
            ? "\n\n🎁 <b>Sovg'a:</b> keyingi soch olish {$l['percent']}% chegirmali!"
            : "\n\n🎁 Sodiqlik: {$l['count']}/{$l['paid']}. Yana " . ($l['paid'] - $l['count']) . " marta kelsangiz, keyingisi {$l['percent']}% chegirmali.";
    }

    // =====================================================================
    //  Baho
    // =====================================================================

    private function sendRatingRequests(): void
    {
        $now  = $this->schedule->now();
        $hour = $now->format('H:i');
        if ($hour < '09:00' || $hour >= '22:30') {
            return; // tunda bezovta qilmaymiz, ertalab yuboriladi
        }
        $after = (int) ($this->config['rating_after_minutes'] ?? 60);
        foreach ($this->db->dueRatings($now->modify('-1 day')->format('Y-m-d'), $now->format('Y-m-d H:i'), $after) as $b) {
            $stars = [];
            for ($i = 1; $i <= 5; $i++) {
                $stars[] = ['text' => "{$i} ⭐", 'callback_data' => "rate:{$b['id']}:{$i}"];
            }
            $result = $this->tg->sendMessage(
                (int) $b['user_id'],
                "💈 <b>Xizmat yoqdimi?</b>\n\n🗓 {$this->when($b)}\n✂️ {$this->e($b['service'])}\n\nBaholang, bu ustaga juda muhim 👇"
                . $this->loyaltyLine((int) $b['user_id']),
                ['inline_keyboard' => [$stars]]
            );
            if ($result !== []) {
                $this->db->markRateAsked((int) $b['id']);
            }
        }
    }

    private function rateCallback(array $cb, int $chatId, int $messageId, int $userId, string $value): void
    {
        [$id, $stars] = array_map('intval', array_pad(explode(':', $value, 2), 2, '0'));
        $b = $this->db->booking($id);
        if ($b === null || (int) $b['user_id'] !== $userId || $stars < 1 || $stars > 5) {
            $this->expire($cb, $chatId, $messageId);
            return;
        }
        if (!$this->db->rate($id, $stars)) {
            $this->tg->answerCallback($cb['id'], "Siz bu navbatga baho bergansiz");
            $this->tg->editMessage($chatId, $messageId, "Rahmat, bahoingiz qabul qilingan: " . str_repeat('⭐', (int) $b['rating']));
            return;
        }
        $this->tg->answerCallback($cb['id'], "Rahmat!");
        $text = "Rahmat! Bahoingiz: " . str_repeat('⭐', $stars);
        if ($stars <= 3) {
            $this->db->setState($userId, 'rnote', ['id' => $id]);
            $this->tg->editMessage($chatId, $messageId, $text . "\n\nNima yoqmadi? Yozib qoldirsangiz, usta albatta o'qiydi.", [
                'inline_keyboard' => [[['text' => 'Yozmayman', 'callback_data' => 'rnoteskip']]],
            ]);
        } else {
            $this->tg->editMessage($chatId, $messageId, $text . "\n\nYana kutib qolamiz! 💈");
        }
        $this->notifyAdmins("⭐ <b>Yangi baho: {$stars}/5</b>\n\n👤 {$this->e($b['name'])}\n🗓 {$this->when($b)}\n✂️ {$this->e($b['service'])}");
    }

    private function skipRatingNote(array $cb, int $chatId, int $messageId, int $userId): void
    {
        if ($this->db->getState($userId)['step'] === 'rnote') {
            $this->db->clearState($userId);
        }
        $this->tg->answerCallback($cb['id']);
        $this->tg->editMessage($chatId, $messageId, "Rahmat! Fikringiz biz uchun muhim. 💈");
    }

    private function receiveRatingNote(int $chatId, int $userId, string $text, array $data): void
    {
        if ($text === '' || mb_strlen($text) > self::NOTE_MAX) {
            $this->tg->sendMessage($chatId, $text === '' ? "Fikringizni matn qilib yozing." : "Juda uzun bo'lib ketdi, " . self::NOTE_MAX . " belgidan oshmasin.");
            return;
        }
        $this->db->clearState($userId);
        $b = $this->db->booking((int) ($data['id'] ?? 0));
        if ($b === null || (int) $b['user_id'] !== $userId) {
            return;
        }
        $this->db->rateNote((int) $b['id'], $text);
        $this->tg->sendMessage($chatId, "Rahmat, fikringizni ustaga yetkazdim. 🙏");
        $this->notifyAdmins("💬 <b>Mijoz fikri</b> (" . str_repeat('⭐', (int) $b['rating']) . ")\n\n👤 {$this->e($b['name'])}\n🗓 {$this->when($b)}\n\n«{$this->e($text)}»");
    }

    // =====================================================================
    //  Hisobot (usta sahifasi)
    // =====================================================================

    private function report(): array
    {
        $today = new DateTimeImmutable($this->schedule->today());
        $first = $today->modify('first day of this month');
        $out   = [];
        foreach ([
            'week'  => ['Bu hafta', $today->modify('-' . ((int) $today->format('N') - 1) . ' days'), $today],
            'month' => ['Bu oy', $first, $today],
            'prev'  => ["O'tgan oy", $first->modify('-1 month'), $first->modify('-1 day')],
        ] as $key => [$title, $from, $to]) {
            $out[$key] = ['title' => $title] + $this->periodStats($from->format('Y-m-d'), $to->format('Y-m-d'));
        }
        return $out;
    }

    private function periodStats(string $from, string $to): array
    {
        $now   = $this->nowString();
        $stats = ['came' => 0, 'money' => 0, 'noshow' => 0, 'cancel' => 0, 'ahead' => 0, 'gift' => 0];
        $services = $days = $ratings = $notes = [];
        foreach ($this->db->bookingsBetween($from, $to) as $b) {
            if ($b['status'] !== 'active') {
                $stats['cancel']++;
                continue;
            }
            if ("{$b['date']} {$b['time']}" > $now) {
                $stats['ahead']++;
                continue;
            }
            if ($b['visit'] === 'noshow') {
                $stats['noshow']++;
                continue;
            }
            $stats['came']++;
            $stats['money'] += (int) $b['price'];
            $stats['gift']  += (int) $b['discount'];
            $services[$b['service']] = ($services[$b['service']] ?? 0) + 1;
            $weekday = (int) date('N', strtotime($b['date']));
            $days[$weekday] = ($days[$weekday] ?? 0) + 1;
            if ($b['rating'] !== null) {
                $ratings[] = (int) $b['rating'];
                if ($b['rating_note'] !== null) {
                    $notes[] = ['stars' => (int) $b['rating'], 'text' => $b['rating_note'], 'name' => $b['name'], 'date' => $b['date']];
                }
            }
        }
        arsort($services);
        arsort($days);
        return $stats + [
            'top'    => array_map(null, array_keys($services), array_values($services)),
            'busy'   => $days === [] ? null : [array_key_first($days), reset($days)], // [hafta kuni 1-7, soni]
            'rating' => $ratings === [] ? null : [round(array_sum($ratings) / count($ratings), 1), count($ratings)],
            'notes'  => array_slice(array_reverse($notes), 0, 5),
        ];
    }

    // =====================================================================
    //  Hammaga xabar
    // =====================================================================

    private function pageBroadcast(array $in): ?string
    {
        $text = is_string($in['text'] ?? null) ? trim($in['text']) : '';
        if (mb_strlen($text) < 2) {
            return "Xabar matnini yozing.";
        }
        if (mb_strlen($text) > self::BROADCAST_MAX) {
            return "Xabar uzun bo'lib ketdi, " . self::BROADCAST_MAX . " belgidan oshmasin.";
        }
        $ids = $this->db->audience($this->adminIds());
        if ($ids === []) {
            return "Hali botdan yozilgan mijoz yo'q.";
        }
        $this->db->queueMessage($ids, "📢 <b>{$this->e($this->config['shop_name'])}</b>\n\n{$this->e($text)}");
        $this->pageExtra = ['info' => count($ids) . " ta mijozga yuboriladi"];
        return null;
    }

    /** Navbatdagi xabarlar, har safar bir qismi. Internet bo'lmasa keyinroq qayta. */
    private function sendOutbox(): void
    {
        foreach ($this->db->outbox(self::OUTBOX_BATCH) as $m) {
            $result = $this->tg->sendMessage((int) $m['user_id'], $m['text'], $this->openButton());
            if ($result === []) {
                $this->db->outboxRetry((int) $m['id'], 5);
                return; // internet yo'q: qolganini keyingi safar
            }
            $this->db->outboxDone((int) $m['id']); // yetib bordi yoki mijoz botni o'chirgan
        }
    }

    // =====================================================================
    //  Kutish ro'yxati
    // =====================================================================

    private function pageWait(int $userId, array $in): ?string
    {
        $date    = is_string($in['date'] ?? null) ? $in['date'] : '';
        $service = is_int($in['svc'] ?? null) ? ($this->config['services'][$in['svc']] ?? null) : null;
        if ($service === null || !$this->isOpen($date)) {
            return "Bu kun ro'yxatda yo'q.";
        }
        if (in_array(true, $this->startTimes($date, $service['minutes']), true)) {
            return "Bu kunda bo'sh vaqt bor, tanlab oling.";
        }
        $this->db->waitFor($userId, $date, $service['minutes']);
        return null;
    }

    private function pageUnwait(int $userId, array $in): ?string
    {
        $this->db->unwait($userId, is_string($in['date'] ?? null) ? $in['date'] : '');
        return null;
    }

    /** Kutilgan kunda bo'sh vaqt chiqsa, mijozga bir marta xabar */
    private function sendWaitlist(): void
    {
        $this->db->dropOldWaits($this->schedule->today());
        $hour = $this->schedule->now()->format('H:i');
        if ($hour < '08:00' || $hour >= $this->config['work_end']) {
            return;
        }
        $free = []; // bir kun va davomiylik uchun bir marta hisoblanadi
        foreach ($this->db->waitlist() as $w) {
            $key = "{$w['date']} {$w['minutes']}";
            $free[$key] ??= $this->isOpen($w['date']) && in_array(true, $this->startTimes($w['date'], (int) $w['minutes']), true);
            if (!$free[$key]) {
                continue;
            }
            $result = $this->tg->sendMessage(
                (int) $w['user_id'],
                "🔔 <b>{$this->schedule->nearLabel($w['date'])} bo'sh vaqt chiqdi!</b>\n\nTezroq band qiling, boshqalar ham kutyapti 👇",
                $this->openButton()
            );
            if ($result !== []) {
                $this->db->unwait((int) $w['user_id'], $w['date']);
            }
        }
    }

    // =====================================================================
    //  Galereya: usta botga rasm yuboradi, sahifada chiqadi
    // =====================================================================

    private function galleryDir(): string
    {
        return $this->config['gallery_dir'] ?? dirname(__DIR__) . '/data/gallery';
    }

    private function receivePhoto(int $chatId, array $message): void
    {
        $photo = end($message['photo']); // Telegram bir nechta o'lcham beradi, oxirgisi eng kattasi
        $file  = $this->tg->request('getFile', ['file_id' => $photo['file_id'] ?? '']);
        $path  = $file['result']['file_path'] ?? null;
        $bytes = is_string($path) ? $this->tg->download($path) : null;
        if ($bytes === null || !str_starts_with($bytes, "\xFF\xD8")) {
            $this->tg->sendMessage($chatId, "Rasmni yuklab bo'lmadi. Qaytadan yuboring.");
            return;
        }
        $dir = $this->galleryDir();
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $name = bin2hex(random_bytes(8)) . '.jpg';
        file_put_contents("{$dir}/{$name}", $bytes);
        $caption = trim(mb_substr((string) ($message['caption'] ?? ''), 0, 100));
        $id      = $this->db->addPhoto($name, $caption === '' ? null : $caption);
        $this->tg->sendMessage(
            $chatId,
            "🖼 <b>Galereyaga qo'shildi</b>, jami " . count($this->db->gallery()) . " ta rasm.\nMijozlar sahifadagi «Ma'lumot» bo'limida ko'radi.",
            ['inline_keyboard' => [[['text' => '🗑 Olib tashlash', 'callback_data' => "adm_galdel:{$id}"]]]]
        );
    }

    /** Rasmni bazadan va papkadan o'chiradi. Topilmasa false. */
    private function deletePhoto(int $id): bool
    {
        $file = $this->db->deletePhoto($id);
        if ($file === null) {
            return false;
        }
        @unlink($this->galleryDir() . '/' . basename($file));
        return true;
    }

    private function pageGallery(): array
    {
        return array_map(fn($p) => [(int) $p['id'], $p['file'], $p['caption']], $this->db->gallery());
    }

    // =====================================================================
    //  «Kelmadi» belgisi
    // =====================================================================

    private function pageVisit(array $in): ?string
    {
        $b = is_int($in['id'] ?? null) ? $this->db->booking($in['id']) : null;
        $oldest = $this->schedule->now()->modify('-' . self::VISIT_DAYS . ' days')->format('Y-m-d');
        if ($b === null || $b['status'] !== 'active' || !$this->schedule->isPast($b['date'], $b['time']) || $b['date'] < $oldest) {
            return "Bu navbatni belgilab bo'lmaydi.";
        }
        $this->db->setVisit((int) $b['id'], (bool) ($in['noshow'] ?? false));
        return null;
    }

    /** Oldin necha marta kelmagan (shu navbatning o'zi hisoblanmaydi) */
    private function noShowsBefore(array $b, array $counts): int
    {
        $n = max($counts['u'][(int) $b['user_id']] ?? 0, $counts['p'][$b['phone']] ?? 0);
        return max(0, $n - (int) ($b['visit'] === 'noshow'));
    }
}
