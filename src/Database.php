<?php

/**
 * Ma'lumotlar bazasi (SQLite). Hammasi bitta faylda: data/bot.sqlite
 *
 * bookings: navbatlar. Bekor qilingani o'chirilmaydi, status = 'cancelled' bo'ladi.
 * blocks:   Arslonbek yopib qo'ygan vaqtlar.
 * days:     alohida ochilgan yoki yopilgan kunlar (masalan, ishlaydigan yakshanba).
 * clients:  mijozning ismi va telefoni, qayta so'ramaslik uchun.
 */
class Database
{
    private PDO $pdo;

    public function __construct(string $path)
    {
        $this->pdo = new PDO('sqlite:' . $path);
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->exec('PRAGMA busy_timeout = 5000');

        $this->pdo->exec('CREATE TABLE IF NOT EXISTS states (user_id INTEGER PRIMARY KEY, step TEXT NOT NULL, data TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS clients (user_id INTEGER PRIMARY KEY, name TEXT NOT NULL, phone TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS blocks (date TEXT NOT NULL, time TEXT NOT NULL, minutes INTEGER NOT NULL, PRIMARY KEY (date, time))');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS days (date TEXT PRIMARY KEY, is_open INTEGER NOT NULL)');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS meta (name TEXT PRIMARY KEY, value TEXT NOT NULL)');
        $this->createBookings();
    }

    private function createBookings(): void
    {
        $columns = array_column($this->all('PRAGMA table_info(bookings)'), 'name');
        if (in_array('status', $columns, true)) {
            return;
        }

        // Eski jadval (birinchi versiya) bo'lsa, ma'lumotni yangisiga ko'chiramiz
        $old = $columns !== [];
        $this->pdo->beginTransaction();
        if ($old) {
            $this->pdo->exec('ALTER TABLE bookings RENAME TO bookings_old');
        }
        $this->pdo->exec("
            CREATE TABLE bookings (
                id           INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id      INTEGER NOT NULL,              -- 0: Arslonbek o'zi qo'shgan mijoz
                name         TEXT    NOT NULL,
                username     TEXT,
                phone        TEXT    NOT NULL DEFAULT '',
                note         TEXT,
                service      TEXT    NOT NULL DEFAULT '',
                price        INTEGER,
                minutes      INTEGER NOT NULL,
                date         TEXT    NOT NULL,
                time         TEXT    NOT NULL,
                status       TEXT    NOT NULL DEFAULT 'active',
                cancelled_by TEXT,
                changes      INTEGER NOT NULL DEFAULT 0,    -- mijoz necha marta o'zgartirgan
                coming       INTEGER NOT NULL DEFAULT 0,    -- 'Kelaman' bosgan
                day_reminded INTEGER NOT NULL DEFAULT 0,
                reminded     INTEGER NOT NULL DEFAULT 0,
                created_at   TEXT    NOT NULL
            )
        ");
        $this->pdo->exec('CREATE INDEX bookings_date ON bookings (date, status)');
        if ($old) {
            $service  = in_array('service', $columns, true) ? "COALESCE(service, '')" : "''";
            $reminded = in_array('reminded', $columns, true) ? 'reminded' : '0';
            $this->pdo->exec("
                INSERT INTO bookings (id, user_id, name, username, phone, note, service, minutes, date, time, reminded, created_at)
                SELECT id, user_id, name, username, phone, note, {$service}, 60, date, time, {$reminded}, created_at
                FROM bookings_old WHERE user_id > 0
            ");
            $this->pdo->exec('INSERT OR IGNORE INTO blocks (date, time, minutes) SELECT date, time, 60 FROM bookings_old WHERE user_id = 0');
            $this->pdo->exec('DROP TABLE bookings_old');
        }
        $this->pdo->commit();
    }

    // ---------- Yordamchi ----------

    private function run(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    private function all(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    // ---------- Navbatlar ----------

    /** Bir kunning faol navbatlari, vaqt tartibida */
    public function dayBookings(string $date): array
    {
        return $this->all("SELECT * FROM bookings WHERE date = ? AND status = 'active' ORDER BY time", [$date]);
    }

    /** Shu sanadan boshlab barcha faol navbatlar, kun va vaqt tartibida */
    public function bookingsFrom(string $date): array
    {
        return $this->all("SELECT * FROM bookings WHERE date >= ? AND status = 'active' ORDER BY date, time", [$date]);
    }

    /** Mijozning hali o'tmagan navbatlari */
    public function upcoming(int $userId, string $now): array
    {
        return $this->all("
            SELECT * FROM bookings
            WHERE user_id = ? AND status = 'active' AND (date || ' ' || time) > ?
            ORDER BY date, time
        ", [$userId, $now]);
    }

    public function booking(int $id): ?array
    {
        return $this->run('SELECT * FROM bookings WHERE id = ?', [$id])->fetch() ?: null;
    }

    /** Shu oraliqda navbat yoki yopilgan vaqt yo'qmi */
    public function isFree(string $date, string $time, int $minutes, int $exceptId = 0): bool
    {
        $from = Schedule::toMinutes($time);
        foreach (array_merge($this->dayBookings($date), $this->blocks($date)) as $row) {
            $start = Schedule::toMinutes($row['time']);
            $own   = isset($row['id']) && (int) $row['id'] === $exceptId;
            if (!$own && $start < $from + $minutes && $start + (int) $row['minutes'] > $from) {
                return false;
            }
        }
        return true;
    }

    /**
     * Navbat qo'shadi. Vaqt band bo'lib qolgan bo'lsa null qaytaradi.
     * $maxActive berilsa, mijozning kelgusi navbatlari shu songa yetganda 0 qaytaradi.
     * Ikkalasi ham bitta qulf ostida tekshiriladi, ikki so'rov bir vaqtda kelsa ham chegaradan oshmaydi.
     */
    public function addBooking(array $b, int $maxActive = 0, string $now = ''): ?int
    {
        return $this->locked(function () use ($b, $maxActive, $now) {
            if ($maxActive > 0 && count($this->upcoming((int) $b['user_id'], $now)) >= $maxActive) {
                return 0;
            }
            if (!$this->isFree($b['date'], $b['time'], $b['minutes'])) {
                return null;
            }
            $b += ['username' => null, 'phone' => '', 'note' => null, 'price' => null, 'day_reminded' => 0, 'reminded' => 0];
            $this->run('
                INSERT INTO bookings (user_id, name, username, phone, note, service, price, minutes, date, time, day_reminded, reminded, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ', [
                $b['user_id'], $b['name'], $b['username'], $b['phone'], $b['note'], $b['service'], $b['price'], $b['minutes'],
                $b['date'], $b['time'], (int) $b['day_reminded'], (int) $b['reminded'], date('Y-m-d H:i:s'),
            ]);
            return (int) $this->pdo->lastInsertId();
        });
    }

    /**
     * Navbatni yangi vaqtga ko'chiradi. Yangi vaqt band bo'lsa, eskisi joyida qoladi va false qaytadi.
     * $maxChanges berilsa, mijoz shuncha marta o'zgartirib bo'lgan navbat ham ko'chmaydi (false).
     * Hammasi bitta qulf ostida: chat va sahifadan bir vaqtda kelsa ham chegaradan oshmaydi.
     */
    public function moveBooking(int $id, string $date, string $time, bool $byClient, bool $dayReminded, bool $reminded, int $maxChanges = 0): bool
    {
        return (bool) $this->locked(function () use ($id, $date, $time, $byClient, $dayReminded, $reminded, $maxChanges) {
            $b = $this->booking($id);
            if ($b === null || $b['status'] !== 'active' || !$this->isFree($date, $time, (int) $b['minutes'], $id)) {
                return false;
            }
            if ($byClient && $maxChanges > 0 && (int) $b['changes'] >= $maxChanges) {
                return false;
            }
            $this->run(
                'UPDATE bookings SET date = ?, time = ?, changes = changes + ?, coming = 0, day_reminded = ?, reminded = ? WHERE id = ?',
                [$date, $time, (int) $byClient, (int) $dayReminded, (int) $reminded, $id]
            );
            return true;
        });
    }

    /** $by: 'client' yoki 'admin'. Allaqachon bekor bo'lgan bo'lsa false. */
    public function cancelBooking(int $id, string $by): bool
    {
        return $this->run("UPDATE bookings SET status = 'cancelled', cancelled_by = ? WHERE id = ? AND status = 'active'", [$by, $id])->rowCount() > 0;
    }

    public function markComing(int $id): void
    {
        $this->run('UPDATE bookings SET coming = 1 WHERE id = ?', [$id]);
    }

    /** Tekshirish va yozish orasiga boshqa yozuv kirib qolmasligi uchun */
    private function locked(callable $work): mixed
    {
        $this->pdo->exec('BEGIN IMMEDIATE');
        try {
            $result = $work();
            $this->pdo->exec('COMMIT');
            return $result;
        } catch (Throwable $e) {
            $this->pdo->exec('ROLLBACK');
            throw $e;
        }
    }

    // ---------- Yopilgan vaqtlar va kunlar ----------

    public function blocks(string $date): array
    {
        return $this->all('SELECT * FROM blocks WHERE date = ? ORDER BY time', [$date]);
    }

    public function block(string $date, string $time, int $minutes): bool
    {
        return (bool) $this->locked(function () use ($date, $time, $minutes) {
            if (!$this->isFree($date, $time, $minutes)) {
                return false;
            }
            $this->run('INSERT INTO blocks (date, time, minutes) VALUES (?, ?, ?)', [$date, $time, $minutes]);
            return true;
        });
    }

    public function unblock(string $date, string $time): void
    {
        $this->run('DELETE FROM blocks WHERE date = ? AND time = ?', [$date, $time]);
    }

    /** null: alohida belgilanmagan, haftalik jadval amal qiladi */
    public function dayOverride(string $date): ?bool
    {
        $value = $this->run('SELECT is_open FROM days WHERE date = ?', [$date])->fetchColumn();
        return $value === false ? null : (bool) $value;
    }

    public function setDay(string $date, bool $open): void
    {
        $this->run('REPLACE INTO days (date, is_open) VALUES (?, ?)', [$date, (int) $open]);
    }

    // ---------- Mijozlar ----------

    public function client(int $userId): ?array
    {
        return $this->run('SELECT name, phone FROM clients WHERE user_id = ?', [$userId])->fetch() ?: null;
    }

    public function saveClient(int $userId, string $name, string $phone): void
    {
        $this->run('REPLACE INTO clients (user_id, name, phone) VALUES (?, ?, ?)', [$userId, $name, $phone]);
    }

    // ---------- Eslatmalar ----------

    /** Ertangi navbati bor, bir kun oldingi eslatma olmagan mijozlar */
    public function dueDayReminders(string $tomorrow): array
    {
        return $this->all("SELECT * FROM bookings WHERE user_id > 0 AND status = 'active' AND day_reminded = 0 AND date = ? ORDER BY time", [$tomorrow]);
    }

    /** Navbati yaqinlashgan, hali eslatma olmagan mijozlar */
    public function dueReminders(string $now, string $until): array
    {
        return $this->all("
            SELECT * FROM bookings
            WHERE user_id > 0 AND status = 'active' AND reminded = 0
              AND (date || ' ' || time) > ? AND (date || ' ' || time) <= ?
        ", [$now, $until]);
    }

    public function markDayReminded(int $id): void
    {
        $this->run('UPDATE bookings SET day_reminded = 1 WHERE id = ?', [$id]);
    }

    public function markReminded(int $id): void
    {
        $this->run('UPDATE bookings SET reminded = 1 WHERE id = ?', [$id]);
    }

    public function meta(string $name): ?string
    {
        $value = $this->run('SELECT value FROM meta WHERE name = ?', [$name])->fetchColumn();
        return $value === false ? null : $value;
    }

    public function setMeta(string $name, string $value): void
    {
        $this->run('REPLACE INTO meta (name, value) VALUES (?, ?)', [$name, $value]);
    }

    /** Bazaning to'liq nusxasini alohida faylga yozadi */
    public function backup(string $file): void
    {
        $this->run('VACUUM INTO ?', [$file]);
    }

    // ---------- Suhbat holati ----------

    public function getState(int $userId): array
    {
        $row = $this->run('SELECT step, data FROM states WHERE user_id = ?', [$userId])->fetch();
        return $row ? ['step' => $row['step'], 'data' => json_decode($row['data'], true)] : ['step' => null, 'data' => []];
    }

    public function setState(int $userId, string $step, array $data): void
    {
        $this->run('REPLACE INTO states (user_id, step, data) VALUES (?, ?, ?)', [$userId, $step, json_encode($data, JSON_UNESCAPED_UNICODE)]);
    }

    public function clearState(int $userId): void
    {
        $this->run('DELETE FROM states WHERE user_id = ?', [$userId]);
    }
}
