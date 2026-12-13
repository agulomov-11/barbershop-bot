<?php

/**
 * Ma'lumotlar bazasi (SQLite) bilan ishlash.
 * Baza bitta fayl: data/bot.sqlite — alohida server o'rnatish shart emas.
 *
 * Eslatma: sartarosh yopib qo'ygan vaqtlar ham bookings jadvalida saqlanadi,
 * faqat ularning user_id = 0. Shunda bitta vaqtni bir paytda ham yopib,
 * ham band qilib bo'lmaydi (UNIQUE cheklovi ikkalasini ham nazorat qiladi).
 */
class Database
{
    private PDO $pdo;

    public function __construct(string $path)
    {
        $this->pdo = new PDO('sqlite:' . $path);
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        // Navbatlar jadvali. UNIQUE(date, time) — bitta vaqtga ikki kishi yozila olmaydi.
        $this->pdo->exec('
            CREATE TABLE IF NOT EXISTS bookings (
                id         INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id    INTEGER NOT NULL,
                name       TEXT    NOT NULL,
                username   TEXT,
                phone      TEXT    NOT NULL,
                note       TEXT,
                date       TEXT    NOT NULL,
                time       TEXT    NOT NULL,
                created_at TEXT    NOT NULL,
                UNIQUE(date, time)
            )
        ');

        // Foydalanuvchi qaysi bosqichda turganini eslab qolish uchun
        $this->pdo->exec('
            CREATE TABLE IF NOT EXISTS states (
                user_id INTEGER PRIMARY KEY,
                step    TEXT NOT NULL,
                data    TEXT NOT NULL
            )
        ');

        $this->migrate();
    }

    /** Eski bazaga yangi ustunlarni qo'shadi (ma'lumotlar o'chib ketmaydi) */
    private function migrate(): void
    {
        $columns = array_column($this->pdo->query('PRAGMA table_info(bookings)')->fetchAll(), 'name');

        if (!in_array('service', $columns, true)) {
            $this->pdo->exec('ALTER TABLE bookings ADD COLUMN service TEXT');
        }
        if (!in_array('reminded', $columns, true)) {
            $this->pdo->exec('ALTER TABLE bookings ADD COLUMN reminded INTEGER NOT NULL DEFAULT 0');
        }
    }

    // ---------- Navbatlar ----------

    /** Shu kundagi band vaqtlar (mijozlar + yopilgan vaqtlar): ['10:00', '14:00', ...] */
    public function bookedTimes(string $date): array
    {
        $stmt = $this->pdo->prepare('SELECT time FROM bookings WHERE date = ?');
        $stmt->execute([$date]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /** Admin uchun: shu kundagi band vaqtlar to'liq ma'lumoti bilan: ['10:00' => [...], ...] */
    public function slotsMap(string $date): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM bookings WHERE date = ?');
        $stmt->execute([$date]);

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[$row['time']] = $row;
        }
        return $map;
    }

    /**
     * Navbat qo'shadi. Vaqt allaqachon band bo'lsa null qaytaradi.
     * (Ikki kishi bir vaqtda bossa ham, UNIQUE cheklovi faqat bittasini o'tkazadi.)
     */
    public function addBooking(
        int $userId, string $name, ?string $username, string $phone, ?string $note,
        ?string $service, string $date, string $time, bool $reminded = false
    ): ?int {
        try {
            $stmt = $this->pdo->prepare('
                INSERT INTO bookings (user_id, name, username, phone, note, service, date, time, created_at, reminded)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ');
            $stmt->execute([$userId, $name, $username, $phone, $note, $service, $date, $time, date('Y-m-d H:i:s'), (int) $reminded]);
            return (int) $this->pdo->lastInsertId();
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') { // UNIQUE buzildi — vaqt band
                return null;
            }
            throw $e;
        }
    }

    public function getBooking(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM bookings WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public function deleteBooking(int $id): void
    {
        $this->pdo->prepare('DELETE FROM bookings WHERE id = ?')->execute([$id]);
    }

    /** Foydalanuvchining hali o'tmagan navbatlari */
    public function upcomingBookings(int $userId, string $now): array
    {
        $stmt = $this->pdo->prepare("
            SELECT * FROM bookings
            WHERE user_id = ? AND (date || ' ' || time) > ?
            ORDER BY date, time
        ");
        $stmt->execute([$userId, $now]);
        return $stmt->fetchAll();
    }

    /** Navbatni bekor qiladi (faqat o'zinikini). Bekor qilingan navbatni qaytaradi. */
    public function cancelBooking(int $id, int $userId): ?array
    {
        $booking = $this->getBooking($id);

        if ($booking === null || (int) $booking['user_id'] !== $userId) {
            return null;
        }

        $this->deleteBooking($id);
        return $booking;
    }

    /** Admin uchun: bir kundagi mijozlar navbatlari (yopilgan vaqtlarsiz) */
    public function bookingsByDate(string $date): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM bookings WHERE date = ? AND user_id > 0 ORDER BY time');
        $stmt->execute([$date]);
        return $stmt->fetchAll();
    }

    /** Mijozning oxirgi marta qoldirgan telefon raqami */
    public function lastPhone(int $userId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT phone FROM bookings WHERE user_id = ? ORDER BY id DESC LIMIT 1');
        $stmt->execute([$userId]);
        return $stmt->fetchColumn() ?: null;
    }

    // ---------- Yopilgan vaqtlar (sartarosh band) ----------

    /** Vaqtni yopadi. Bu vaqtga allaqachon kimdir yozilgan bo'lsa false qaytaradi. */
    public function blockSlot(string $date, string $time): bool
    {
        return $this->addBooking(0, '🔒 Yopiq', null, '', null, null, $date, $time, true) !== null;
    }

    public function unblockSlot(string $date, string $time): void
    {
        $this->pdo->prepare('DELETE FROM bookings WHERE date = ? AND time = ? AND user_id = 0')->execute([$date, $time]);
    }

    public function unblockDay(string $date): void
    {
        $this->pdo->prepare('DELETE FROM bookings WHERE date = ? AND user_id = 0')->execute([$date]);
    }

    // ---------- Eslatmalar ----------

    /** Vaqti yaqinlashgan va hali eslatma yuborilmagan navbatlar */
    public function dueReminders(string $now, string $until): array
    {
        $stmt = $this->pdo->prepare("
            SELECT * FROM bookings
            WHERE user_id > 0 AND reminded = 0
              AND (date || ' ' || time) > ? AND (date || ' ' || time) <= ?
        ");
        $stmt->execute([$now, $until]);
        return $stmt->fetchAll();
    }

    public function markReminded(int $id): void
    {
        $this->pdo->prepare('UPDATE bookings SET reminded = 1 WHERE id = ?')->execute([$id]);
    }

    // ---------- Foydalanuvchi holati ----------

    public function getState(int $userId): array
    {
        $stmt = $this->pdo->prepare('SELECT step, data FROM states WHERE user_id = ?');
        $stmt->execute([$userId]);
        $row = $stmt->fetch();

        if (!$row) {
            return ['step' => null, 'data' => []];
        }
        return ['step' => $row['step'], 'data' => json_decode($row['data'], true)];
    }

    public function setState(int $userId, string $step, array $data): void
    {
        $stmt = $this->pdo->prepare('REPLACE INTO states (user_id, step, data) VALUES (?, ?, ?)');
        $stmt->execute([$userId, $step, json_encode($data, JSON_UNESCAPED_UNICODE)]);
    }

    public function clearState(int $userId): void
    {
        $this->pdo->prepare('DELETE FROM states WHERE user_id = ?')->execute([$userId]);
    }
}
