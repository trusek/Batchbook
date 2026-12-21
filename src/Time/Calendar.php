<?php

namespace App\Time;

use App\Kernel;
use Psr\Clock\ClockInterface;

/**
 * Dzień kalendarzowy w Polsce: „dziś” to zawsze dzień polski, niezależnie od strefy zegara, serwera czy przeglądarki.
 * Dzień to północ czasu polskiego.
 */
final class Calendar
{
    public function __construct(private readonly ClockInterface $clock)
    {
    }

    public function today(): \DateTimeImmutable
    {
        return self::dayInPoland($this->clock->now());
    }

    /**
     * Wpis z dzisiejszą datą należy już do dziennika, więc plan zaczyna się od jutra.
     */
    public function firstFutureDay(): \DateTimeImmutable
    {
        return $this->today()->modify('+1 day');
    }

    public function isFuture(\DateTimeInterface $date): bool
    {
        return $date >= $this->firstFutureDay();
    }

    /**
     * Plan na dziś nie jest jeszcze zaległy: staje się nim dopiero od następnego dnia w Polsce.
     */
    public function isOverdue(\DateTimeInterface $planDate): bool
    {
        return $planDate < $this->today();
    }

    /**
     * Słowami, nie liczbą dni: czytający ma bez liczenia wiedzieć, kiedy coś się działo. Godzina nie ma znaczenia,
     * więc sprawdzenie z 23:55 jest „wczoraj” już pięć minut po północy w Polsce.
     */
    public function describeDay(\DateTimeInterface $date): string
    {
        return self::describeDaysFromToday($this->daysFromToday($date));
    }

    /**
     * Dzień rozpoczęcia nastawu to „dzień 1”.
     */
    public function describeBatchDay(\DateTimeInterface $startDate): string
    {
        $days = $this->daysFromToday($startDate);

        return $days <= 0 ? 'dzień '.(1 - $days) : 'start '.self::describeDaysFromToday($days);
    }

    private function daysFromToday(\DateTimeInterface $date): int
    {
        return self::daysBetween($this->today(), $date);
    }

    private static function describeDaysFromToday(int $days): string
    {
        return match (true) {
            0 === $days => 'dziś',
            -1 === $days => 'wczoraj',
            1 === $days => 'jutro',
            $days < 0 => -$days.' dni temu',
            default => 'za '.$days.' dni',
        };
    }

    /**
     * @return int dodatnia, gdy dzień $to jest później niż dzień $from
     */
    public static function daysBetween(\DateTimeInterface $from, \DateTimeInterface $to): int
    {
        // Doba w dniu zmiany czasu ma 23 albo 25 godzin, więc różnicę dat liczy się w UTC, gdzie każda ma 24.
        $utc = new \DateTimeZone('UTC');
        $fromDay = new \DateTimeImmutable(self::dayInPoland($from)->format('Y-m-d'), $utc);
        $toDay = new \DateTimeImmutable(self::dayInPoland($to)->format('Y-m-d'), $utc);

        return (int) $fromDay->diff($toDay)->format('%r%a');
    }

    /**
     * @param string $date RRRR-MM-DD
     *
     * @return ?\DateTimeImmutable null, gdy zapis nie jest istniejącą datą (np. 2026-02-30)
     */
    public static function parseDay(string $date): ?\DateTimeImmutable
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone(Kernel::TIMEZONE));

        // createFromFormat przenosi nieistniejący dzień na następny miesiąc, więc poprawność sprawdza zapis zwrotny.
        return false !== $parsed && $parsed->format('Y-m-d') === $date ? $parsed : null;
    }

    public static function dayInPoland(\DateTimeInterface $moment): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($moment)->setTimezone(new \DateTimeZone(Kernel::TIMEZONE))->setTime(0, 0);
    }
}
