<?php

namespace App\Tests\Time;

use App\Time\Calendar;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Translation\TranslatableMessage;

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

        self::assertSame('today', self::inEnglish($calendar->describeDay(self::polishDay('2026-03-15'))));
        self::assertSame('yesterday', self::inEnglish($calendar->describeDay(self::polishDay('2026-03-14'))));
        self::assertSame('tomorrow', self::inEnglish($calendar->describeDay(self::polishDay('2026-03-16'))));
        self::assertSame('3 days ago', self::inEnglish($calendar->describeDay(self::polishDay('2026-03-12'))));
        self::assertSame('in 3 days', self::inEnglish($calendar->describeDay(self::polishDay('2026-03-18'))));
    }

    public function testDescriptionDoesNotJumpAcrossDaylightSavingChange(): void
    {
        self::assertSame('tomorrow', self::inEnglish(self::calendarAt('2026-03-28 23:30 Europe/Warsaw')->describeDay(self::polishDay('2026-03-29'))));
        self::assertSame('in 2 days', self::inEnglish(self::calendarAt('2026-03-28 23:30 Europe/Warsaw')->describeDay(self::polishDay('2026-03-30'))));
        self::assertSame('yesterday', self::inEnglish(self::calendarAt('2026-10-26 00:30 Europe/Warsaw')->describeDay(self::polishDay('2026-10-25'))));
    }

    public function testCheckTimeInUtcJustAfterPolishMidnightIsToday(): void
    {
        // 23:30 UTC in winter is already 00:30 of the next day in Poland.
        $calendar = self::calendarAt('2026-12-22 06:00 Europe/Warsaw');

        self::assertSame('today', self::inEnglish($calendar->describeDay(new \DateTimeImmutable('2026-12-21 23:30', new \DateTimeZone('UTC')))));
    }

    public function testDescribesBatchDayCountingStartDayAsDayOne(): void
    {
        $calendar = self::calendarAt('2026-03-15 12:00 Europe/Warsaw');

        self::assertSame('day 1', self::inEnglish($calendar->describeBatchDay(self::polishDay('2026-03-15'))));
        self::assertSame('day 25', self::inEnglish($calendar->describeBatchDay(self::polishDay('2026-02-19'))));
        self::assertSame('starts tomorrow', self::inEnglish($calendar->describeBatchDay(self::polishDay('2026-03-16'))));
        self::assertSame('starts in 3 days', self::inEnglish($calendar->describeBatchDay(self::polishDay('2026-03-18'))));
    }

    private static function inEnglish(TranslatableMessage $message): string
    {
        return $message->trans(new IdentityTranslator());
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
