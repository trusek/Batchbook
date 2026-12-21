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
        self::assertNull(Calendar::parseDay('2026-02-30'));
        self::assertNull(Calendar::parseDay('15.03.2026'));
        self::assertNull(Calendar::parseDay('2026-03-15 12:00'));
    }

    public function testDescribesDayInWords(): void
    {
        $calendar = self::calendarAt('2026-03-15 12:00 Europe/Warsaw');

        self::assertSame('dziś', $calendar->describeDay(self::polishDay('2026-03-15')));
        self::assertSame('wczoraj', $calendar->describeDay(self::polishDay('2026-03-14')));
        self::assertSame('jutro', $calendar->describeDay(self::polishDay('2026-03-16')));
        self::assertSame('3 dni temu', $calendar->describeDay(self::polishDay('2026-03-12')));
        self::assertSame('za 3 dni', $calendar->describeDay(self::polishDay('2026-03-18')));
    }

    public function testDescriptionDoesNotJumpAcrossDaylightSavingChange(): void
    {
        self::assertSame('jutro', self::calendarAt('2026-03-28 23:30 Europe/Warsaw')->describeDay(self::polishDay('2026-03-29')));
        self::assertSame('za 2 dni', self::calendarAt('2026-03-28 23:30 Europe/Warsaw')->describeDay(self::polishDay('2026-03-30')));
        self::assertSame('wczoraj', self::calendarAt('2026-10-26 00:30 Europe/Warsaw')->describeDay(self::polishDay('2026-10-25')));
    }

    public function testCheckTimeInUtcJustAfterPolishMidnightIsToday(): void
    {
        // 23:30 UTC zimą to już 00:30 następnego dnia w Polsce.
        $calendar = self::calendarAt('2026-12-22 06:00 Europe/Warsaw');

        self::assertSame('dziś', $calendar->describeDay(new \DateTimeImmutable('2026-12-21 23:30', new \DateTimeZone('UTC'))));
    }

    public function testDescribesBatchDayCountingStartDayAsDayOne(): void
    {
        $calendar = self::calendarAt('2026-03-15 12:00 Europe/Warsaw');

        self::assertSame('dzień 1', $calendar->describeBatchDay(self::polishDay('2026-03-15')));
        self::assertSame('dzień 25', $calendar->describeBatchDay(self::polishDay('2026-02-19')));
        self::assertSame('start jutro', $calendar->describeBatchDay(self::polishDay('2026-03-16')));
        self::assertSame('start za 3 dni', $calendar->describeBatchDay(self::polishDay('2026-03-18')));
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
