<?php

namespace App\Tests\Time;

use App\Time\Calendar;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class CalendarTest extends TestCase
{
    public function testTomorrowBecomesTodayExactlyAtPolishMidnight(): void
    {
        $tomorrow = self::polishDay('2026-03-16');

        $beforeMidnight = self::calendarAt('2026-03-15 23:59 Europe/Warsaw');
        self::assertEquals(self::polishDay('2026-03-15'), $beforeMidnight->today());
        self::assertEquals($tomorrow, $beforeMidnight->firstFutureDay());
        self::assertTrue($beforeMidnight->isFuture($tomorrow));

        $atMidnight = self::calendarAt('2026-03-16 00:00 Europe/Warsaw');
        self::assertEquals($tomorrow, $atMidnight->today());
        self::assertEquals(self::polishDay('2026-03-17'), $atMidnight->firstFutureDay());
        self::assertFalse($atMidnight->isFuture($tomorrow));
    }

    public function testClockInUtcGivesPolishDay(): void
    {
        $calendar = self::calendarAt('2026-03-15 23:30 UTC');

        self::assertEquals(self::polishDay('2026-03-16'), $calendar->today());
    }

    public function testMomentInAnotherZoneFallsOnPolishDay(): void
    {
        // 23:30 UTC to już 01:30 następnego dnia w Polsce; 18:30 w Nowym Jorku to 00:30 w Polsce.
        self::assertEquals(self::polishDay('2026-06-11'), Calendar::dayInPoland(new \DateTimeImmutable('2026-06-10 23:30', new \DateTimeZone('UTC'))));
        self::assertEquals(self::polishDay('2026-06-11'), Calendar::dayInPoland(new \DateTimeImmutable('2026-06-10 18:30', new \DateTimeZone('America/New_York'))));
        self::assertEquals(self::polishDay('2026-06-10'), Calendar::dayInPoland(new \DateTimeImmutable('2026-06-10 17:59', new \DateTimeZone('America/New_York'))));
    }

    public function testDaysBetweenDoNotJumpAcrossDaylightSavingChange(): void
    {
        self::assertSame(1, Calendar::daysBetween(self::polishDay('2026-03-29'), self::polishDay('2026-03-30')));
        self::assertSame(2, Calendar::daysBetween(self::polishDay('2026-03-28'), self::polishDay('2026-03-30')));
        self::assertSame(1, Calendar::daysBetween(self::polishDay('2026-10-25'), self::polishDay('2026-10-26')));
        self::assertSame(-2, Calendar::daysBetween(self::polishDay('2026-10-26'), self::polishDay('2026-10-24')));
    }

    public function testParseDayGivesPolishMidnightOrNullForInvalidDate(): void
    {
        self::assertEquals(self::polishDay('2026-03-29'), Calendar::parseDay('2026-03-29'));
        // PHP przenosi 30 lutego na 2 marca; taki zapis to błąd, a nie inny dzień.
        self::assertNull(Calendar::parseDay('2026-02-30'));
        self::assertNull(Calendar::parseDay('15.03.2026'));
        self::assertNull(Calendar::parseDay('2026-03-15 12:00'));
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
