<?php

/**
 * Ish jadvali: kunlar, vaqtlar, tushlik va xizmat davomiyligi.
 * Bazaga murojaat qilmaydi, faqat sana va vaqt hisoblari.
 *
 * Kun 30 daqiqalik "katak"larga bo'lingan (slot_minutes).
 * 1 soatlik xizmat ketma-ket ikkita katakni oladi.
 */
class Schedule
{
    private const WEEKDAYS = [
        1 => 'Dushanba', 2 => 'Seshanba', 3 => 'Chorshanba', 4 => 'Payshanba',
        5 => 'Juma', 6 => 'Shanba', 7 => 'Yakshanba',
    ];
    private const MONTHS = [
        1 => 'yanvar', 'fevral', 'mart', 'aprel', 'may', 'iyun',
        'iyul', 'avgust', 'sentabr', 'oktabr', 'noyabr', 'dekabr',
    ];

    /** @param ?DateTimeImmutable $fixedNow Faqat sinov uchun: "hozirgi vaqt"ni qo'lda berish */
    public function __construct(
        private array $config,
        private ?DateTimeImmutable $fixedNow = null,
    ) {
    }

    public function now(): DateTimeImmutable
    {
        return $this->fixedNow ?? new DateTimeImmutable('now');
    }

    public function today(): string
    {
        return $this->now()->format('Y-m-d');
    }

    public function tomorrow(): string
    {
        return $this->now()->modify('+1 day')->format('Y-m-d');
    }

    /** '12:30' → 750 (yarim tundan o'tgan daqiqalar) */
    public static function toMinutes(string $time): int
    {
        [$h, $m] = explode(':', $time);
        return (int) $h * 60 + (int) $m;
    }

    /** 750 → '12:30' */
    public static function toTime(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    public function step(): int
    {
        return (int) $this->config['slot_minutes'];
    }

    /** Ish kunidagi barcha kataklar, tushliksiz: ['10:00', '10:30', ...] */
    public function cells(): array
    {
        $step  = $this->step();
        $end   = self::toMinutes($this->config['work_end']);
        $from  = self::toMinutes($this->config['break_start'] ?? '00:00');
        $to    = self::toMinutes($this->config['break_end'] ?? '00:00');
        $cells = [];

        for ($t = self::toMinutes($this->config['work_start']); $t + $step <= $end; $t += $step) {
            $inBreak = $t < $to && $t + $step > $from;
            if (!$inBreak) {
                $cells[] = self::toTime($t);
            }
        }
        return $cells;
    }

    /** Xizmat ish vaqtiga sig'adimi (tushlikka yoki kun oxiridan keyinga o'tib ketmasin) */
    public function fits(string $time, int $minutes): bool
    {
        $cells = $this->cells();
        $start = self::toMinutes($time);
        for ($t = $start; $t < $start + $minutes; $t += $this->step()) {
            if (!in_array(self::toTime($t), $cells, true)) {
                return false;
            }
        }
        return true;
    }

    public function start(string $date, string $time): DateTimeImmutable
    {
        return DateTimeImmutable::createFromFormat('!Y-m-d H:i', "$date $time");
    }

    public function isPast(string $date, string $time): bool
    {
        return $this->start($date, $time) <= $this->now();
    }

    /** Navbatgacha necha daqiqa qoldi */
    public function minutesUntil(string $date, string $time): int
    {
        return intdiv($this->start($date, $time)->getTimestamp() - $this->now()->getTimestamp(), 60);
    }

    /** Bugundan boshlab ko'rsatiladigan sanalar (dam olish kunlari bilan birga) */
    public function dates(): array
    {
        $dates = [];
        for ($i = 0; $i < $this->config['days_ahead']; $i++) {
            $dates[] = $this->now()->modify("+{$i} day")->format('Y-m-d');
        }
        return $dates;
    }

    /** Haftalik jadval bo'yicha ish kunimi (yakshanba emasmi) */
    public function isWorkday(string $date): bool
    {
        $day = (int) $this->start($date, '00:00')->format('N');
        return !in_array($day, $this->config['days_off'], true);
    }

    /** '2026-12-14' → 'Dushanba, 14-dekabr' */
    public function label(string $date): string
    {
        $day = $this->start($date, '00:00');
        return self::WEEKDAYS[(int) $day->format('N')] . ', ' . $day->format('j') . '-' . self::MONTHS[(int) $day->format('n')];
    }

    /** [7] → ['Yakshanba'] */
    public function weekdayNames(array $days): array
    {
        $days = array_values(array_intersect(array_keys(self::WEEKDAYS), $days));
        return array_map(fn($d) => self::WEEKDAYS[$d], $days);
    }

    /** 'Bugun, 14-dekabr', 'Ertaga, 15-dekabr' yoki 'Chorshanba, 16-dekabr' */
    public function nearLabel(string $date): string
    {
        $rest = substr($this->label($date), strpos($this->label($date), ',') ?: 0);
        return match ($date) {
            $this->today()    => 'Bugun' . $rest,
            $this->tomorrow() => 'Ertaga' . $rest,
            default           => $this->label($date),
        };
    }

    /** Tugmalar uchun qisqa: 'Du, 14.12' */
    public function shortLabel(string $date): string
    {
        $day = $this->start($date, '00:00');
        return mb_substr(self::WEEKDAYS[(int) $day->format('N')], 0, 2) . ', ' . $day->format('d.m');
    }

    /** '10:00–11:00' */
    public function range(string $time, int $minutes): string
    {
        return $time . '–' . self::toTime(self::toMinutes($time) + $minutes);
    }
}
