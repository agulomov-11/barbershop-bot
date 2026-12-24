<?php

/**
 * O'zi vaqtida bajariladigan ishlar. bot.php taxminan har 20 soniyada tick() ni chaqiradi.
 * BookingBot ichida ishlaydi.
 *
 * Telegram bo'sh javob ([]) qaytarsa, internet yo'q: eslatma belgilanmaydi va keyinroq qayta yuboriladi.
 */
trait Reminders
{
    public function tick(?string $backupDir = null): void
    {
        $jobs = [
            fn() => $this->sendDailyList(),
            fn() => $this->sendDayReminders(),
            fn() => $this->sendHourReminders(),
            fn() => $this->sendRatingRequests(),
            fn() => $this->sendWaitlist(),
            fn() => $this->sendOutbox(),
            fn() => $backupDir === null ? null : $this->dailyBackup($backupDir),
        ];
        foreach ($jobs as $job) {
            try {
                $job();
            } catch (Throwable $e) { // bittasidagi xato qolganini to'xtatmasin
                echo "Eslatma xatosi: {$e->getMessage()}\n";
            }
        }
    }

    /** Yangi navbat uchun vaqti o'tgan eslatmalarni "yuborilgan" deb belgilab qo'yamiz */
    private function reminderFlags(string $date, string $time): array
    {
        $evening = $this->schedule->start($date, $this->config['day_reminder_time'])->modify('-1 day');
        return [
            'day_reminded' => $this->schedule->now() >= $evening,
            'reminded'     => $this->schedule->minutesUntil($date, $time) <= $this->config['reminder_minutes'],
        ];
    }

    /** Har kuni ertalab ustaga bugungi ro'yxat */
    private function sendDailyList(): void
    {
        $now   = $this->schedule->now()->format('H:i');
        $today = $this->schedule->today();
        if ($now < $this->config['daily_list_time'] || $now >= $this->config['work_end'] || $this->db->meta('daily_list') === $today) {
            return;
        }
        if (!$this->isOpen($today) && $this->db->dayBookings($today) === []) {
            return; // dam olish kuni
        }
        $delivered = false;
        foreach ($this->adminIds() as $id) {
            foreach ($this->dayListMessages($today) as $i => $text) {
                $result    = $this->tg->sendMessage($id, ($i === 0 ? "☀️ <b>Bugungi ishlar</b>\n\n" : '') . $text, $this->openButton('mine'));
                $delivered = $delivered || $result !== [];
            }
        }
        if ($delivered) {
            $this->db->setMeta('daily_list', $today);
        }
    }

    /** Bir kun oldin kechqurun: keladi, vaqtini o'zgartiradi yoki bekor qiladi */
    private function sendDayReminders(): void
    {
        $now = $this->schedule->now()->format('H:i');
        if ($now < $this->config['day_reminder_time'] || $now >= self::DAY_REMINDER_UNTIL) {
            return;
        }
        foreach ($this->db->dueDayReminders($this->schedule->tomorrow()) as $b) {
            $canMove = $this->moveProblem($b) === null;
            $rows    = [[['text' => '👍 Kelaman', 'callback_data' => "ok:{$b['id']}"]]];
            if ($canMove && !$this->pageMode()) {
                $rows[] = [['text' => "🔄 Vaqtini o'zgartirish", 'callback_data' => "mv:{$b['id']}"]];
            }
            $rows[] = $this->pageMode()
                ? $this->openButton('mine')['inline_keyboard'][0]
                : [['text' => '❌ Bekor qilish', 'callback_data' => "del:{$b['id']}"]];

            $result = $this->tg->sendMessage(
                (int) $b['user_id'],
                "🔔 <b>Ertaga navbatingiz bor</b>\n\n🗓 {$this->when($b)}\n✂️ {$this->serviceText($b)}\n📍 {$this->e($this->config['address'])}"
                . ($canMove ? "\n\n⚠️ Vaqtini faqat bugun o'zgartira olasiz. Ertaga faqat bekor qilish mumkin." : ''),
                ['inline_keyboard' => $rows]
            );
            if ($result !== []) {
                $this->db->markDayReminded((int) $b['id']);
            }
        }
    }

    private function sendHourReminders(): void
    {
        $now   = $this->schedule->now();
        $until = $now->modify("+{$this->config['reminder_minutes']} minutes");
        foreach ($this->db->dueReminders($now->format('Y-m-d H:i'), $until->format('Y-m-d H:i')) as $b) {
            $result = $this->tg->sendMessage(
                (int) $b['user_id'],
                "⏰ <b>Navbatingizga {$this->timeLeft($b)} qoldi</b>\n\n🗓 {$this->when($b)}\n📍 {$this->e($this->config['address'])}\n📞 {$this->e($this->config['shop_phone'])}",
                $this->openButton('mine') ?? ['inline_keyboard' => [[['text' => '❌ Kela olmayman', 'callback_data' => "del:{$b['id']}"]]]]
            );
            if ($result !== []) {
                $this->db->markReminded((int) $b['id']);
            }
        }
    }

    /** Kuniga bir marta bazaning nusxasi, oxirgi 14 kunligi saqlanadi */
    private function dailyBackup(string $dir): void
    {
        $file = "{$dir}/bot-{$this->schedule->today()}.sqlite";
        if (file_exists($file)) {
            return;
        }
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $this->db->backup($file);
        $files = glob("{$dir}/bot-*.sqlite");
        sort($files);
        foreach (array_slice($files, 0, -self::KEEP_BACKUPS) as $old) {
            unlink($old);
        }
    }
}
