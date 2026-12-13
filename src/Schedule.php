<?php

/**
 * Ish jadvali: qaysi kunlar ishlaydi, qaysi vaqtlarga yozilish mumkin.
 * Bazaga murojaat qilmaydi — faqat sana va vaqt hisoblari.
 */
class Schedule
{
    private const WEEKDAYS = [
        1 => 'Dushanba', 2 => 'Seshanba', 3 => 'Chorshanba', 4 => 'Payshanba',
        5 => 'Juma', 6 => 'Shanba', 7 => 'Yakshanba',
    ];

    /**
     * @param array $config      config.php dagi sozlamalar
     * @param ?DateTimeImmutable $fixedNow  Faqat test uchun: "hozirgi vaqt"ni qo'lda berish
     */
    public function __construct(
        private array $config,
        private ?DateTimeImmutable $fixedNow = null,
    ) {
    }

    public function now(): DateTimeImmutable
    {
        return $this->fixedNow ?? new DateTimeImmutable('now');
    }

    /** Ish kunidagi barcha vaqtlar: ['09:00', '10:00', ...] */
    public function slots(): array
    {
        $step  = $this->config['slot_minutes'];
        $time  = DateTimeImmutable::createFromFormat('!H:i', $this->config['work_start']);
        $end   = DateTimeImmutable::createFromFormat('!H:i', $this->config['work_end']);
        $slots = [];

        // Xizmat ish vaqti tugashidan oldin yakunlanishi kerak
        while ($time->modify("+{$step} minutes") <= $end) {
            $slots[] = $time->format('H:i');
            $time = $time->modify("+{$step} minutes");
        }
        return $slots;
    }

    public function isPast(string $date, string $time): bool
    {
        $moment = DateTimeImmutable::createFromFormat('!Y-m-d H:i', "$date $time");
        return $moment <= $this->now();
    }

    /** Shu kunning hali o'tmagan vaqtlari */
    public function futureSlots(string $date): array
    {
        return array_values(array_filter(
            $this->slots(),
            fn(string $time) => !$this->isPast($date, $time)
        ));
    }

    /** Yozilish mumkin bo'lgan kunlar: ['2026-12-14' => 'Du, 14.12', ...] */
    public function availableDays(): array
    {
        $today = $this->now()->setTime(0, 0);
        $days  = [];

        for ($i = 0; $i < $this->config['days_ahead']; $i++) {
            $day = $today->modify("+{$i} day");

            if (in_array((int) $day->format('N'), $this->config['days_off'], true)) {
                continue; // dam olish kuni
            }

            $date = $day->format('Y-m-d');
            if ($this->futureSlots($date) === []) {
                continue; // bugungi ish vaqti tugagan
            }

            $days[$date] = $this->label($date, true);
        }
        return $days;
    }

    /** Shu kun va vaqtga yozilish mumkinmi (jadval bo'yicha, bandligini hisobga olmasdan) */
    public function isBookable(string $date, string $time): bool
    {
        return isset($this->availableDays()[$date])
            && in_array($time, $this->slots(), true)
            && !$this->isPast($date, $time);
    }

    /** '2026-12-14' → 'Dushanba, 14.12.2026' yoki qisqa: 'Du, 14.12' */
    public function label(string $date, bool $short = false): string
    {
        $day  = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $name = self::WEEKDAYS[(int) $day->format('N')];

        return $short
            ? mb_substr($name, 0, 2) . ', ' . $day->format('d.m')
            : $name . ', ' . $day->format('d.m.Y');
    }
}
