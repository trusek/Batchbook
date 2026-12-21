<?php

namespace App\Tests\Time;

use App\Time\Calendar;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class CalendarTest extends TestCase
{
    public function testTomorrowBecomesTodayExactlyAtPolishMidnight(): void
    {
        $tomorrow = new \DateTimeImmutable('2026-03-16 00:00', new \DateTimeZone('Europe/Warsaw'));

        $beforeMidnight = self::calendarAt('2026-03-15 23:59 Europe/Warsaw');
        self::assertEquals($tomorrow, $beforeMidnight->firstFutureDay());
        self::assertTrue($beforeMidnight->isFuture($tomorrow));

        $atMidnight = self::calendarAt('2026-03-16 00:00 Europe/Warsaw');
        self::assertEquals(new \DateTimeImmutable('2026-03-17 00:00', new \DateTimeZone('Europe/Warsaw')), $atMidnight->firstFutureDay());
        self::assertFalse($atMidnight->isFuture($tomorrow));
    }

    public function testClockInUtcGivesPolishDay(): void
    {
        $calendar = self::calendarAt('2026-03-15 23:30 UTC');

        self::assertEquals(new \DateTimeImmutable('2026-03-16 00:00', new \DateTimeZone('Europe/Warsaw')), $calendar->today());
    }

    public function testDaysBetweenDoNotJumpAcrossDaylightSavingChange(): void
    {
        self::assertSame(1, Calendar::daysBetween(self::polishDay('2026-03-29'), self::polishDay('2026-03-30')));
        self::assertSame(2, Calendar::daysBetween(self::polishDay('2026-03-28'), self::polishDay('2026-03-30')));
        self::assertSame(1, Calendar::daysBetween(self::polishDay('2026-10-25'), self::polishDay('2026-10-26')));
        self::assertSame(-2, Calendar::daysBetween(self::polishDay('2026-10-26'), self::polishDay('2026-10-24')));
    }

    private static function polishDay(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date, new \DateTimeZone('Europe/Warsaw'));
    }

    private static function calendarAt(string $now): Calendar
    {
        return new Calendar(new MockClock($now));
    }
}
