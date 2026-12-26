<?php

namespace App\Time;

use App\Kernel;
use Psr\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * A calendar day in Poland: "today" is always the Polish day, whatever the time zone of the clock, the server or
 * the browser. A day is midnight, Polish time.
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
     * An entry dated today already belongs to the Journal, so a plan starts tomorrow.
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
     * A plan for today is not overdue yet: it becomes overdue only from the next day in Poland.
     */
    public function isOverdue(\DateTimeInterface $planDate): bool
    {
        return $planDate < $this->today();
    }

    /**
     * In words, not as a number of days: the reader should know when something happened without counting. The
     * time does not matter, so a check from 23:55 is "yesterday" just five minutes after midnight in Poland.
     */
    public function describeDay(\DateTimeInterface $date): TranslatableMessage
    {
        return self::describeDaysFromToday($this->daysFromToday($date));
    }

    /**
     * The day a batch starts is "day 1".
     */
    public function describeBatchDay(\DateTimeInterface $startDate): TranslatableMessage
    {
        $days = $this->daysFromToday($startDate);

        return $days <= 0
            ? new TranslatableMessage('day %count%', ['%count%' => 1 - $days])
            : new TranslatableMessage('starts %when%', ['%when%' => self::describeDaysFromToday($days)]);
    }

    private function daysFromToday(\DateTimeInterface $date): int
    {
        return self::daysBetween($this->today(), $date);
    }

    private static function describeDaysFromToday(int $days): TranslatableMessage
    {
        return match (true) {
            0 === $days => new TranslatableMessage('today'),
            -1 === $days => new TranslatableMessage('yesterday'),
            1 === $days => new TranslatableMessage('tomorrow'),
            $days < 0 => new TranslatableMessage('%count% days ago', ['%count%' => -$days]),
            default => new TranslatableMessage('in %count% days', ['%count%' => $days]),
        };
    }

    /**
     * @return int positive when the day of $to is later than the day of $from
     */
    public static function daysBetween(\DateTimeInterface $from, \DateTimeInterface $to): int
    {
        // A day on which the clocks change has 23 or 25 hours, so the date difference is computed in UTC,
        // where every day has 24.
        $utc = new \DateTimeZone('UTC');
        $fromDay = new \DateTimeImmutable(self::dayInPoland($from)->format('Y-m-d'), $utc);
        $toDay = new \DateTimeImmutable(self::dayInPoland($to)->format('Y-m-d'), $utc);

        return (int) $fromDay->diff($toDay)->format('%r%a');
    }

    /**
     * @param string $date YYYY-MM-DD
     *
     * @return ?\DateTimeImmutable null when the text is not an existing date (e.g. 2026-02-30)
     */
    public static function parseDay(string $date): ?\DateTimeImmutable
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone(Kernel::TIMEZONE));

        // createFromFormat moves a non-existent day to the next month, so formatting the result back
        // verifies it.
        return false !== $parsed && $parsed->format('Y-m-d') === $date ? $parsed : null;
    }

    public static function dayInPoland(\DateTimeInterface $moment): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($moment)->setTimezone(new \DateTimeZone(Kernel::TIMEZONE))->setTime(0, 0);
    }
}
