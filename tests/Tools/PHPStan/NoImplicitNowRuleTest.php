<?php

namespace App\Tests\Tools\PHPStan;

use App\Tools\PHPStan\NoImplicitNowRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<NoImplicitNowRule>
 */
final class NoImplicitNowRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new NoImplicitNowRule();
    }

    public function testReportsReadingCurrentTimeOutsideClock(): void
    {
        $this->analyse([__DIR__.'/data/implicit-now.php'], [
            ['Take "now" from ClockInterface, not from time().', 9],
            ['Take "now" from ClockInterface, not from strtotime().', 10],
            ['Take "now" from ClockInterface, not from date() without a timestamp.', 11],
            ['Take "now" from ClockInterface, not from gmdate() without a timestamp.', 13],
            ['Take "now" from ClockInterface, not from new DateTime() without a date.', 15],
            ['Take "now" from ClockInterface, not from new DateTimeImmutable() without a date.', 16],
            ['Take "now" from ClockInterface, not from new DateTimeImmutable() without a date.', 17],
            ['Take "now" from ClockInterface, not from date_create() without a date.', 20],
            ['Take "now" from ClockInterface, not from date_create_immutable() without a date.', 21],
            ['Take "now" from ClockInterface, not from new DateTimeImmutable() without a date.', 23],
            ['Take "now" from ClockInterface, not from new DateTimeImmutable() without a date.', 24],
            ['Take "now" from ClockInterface, not from new DateTimeImmutable() without a date.', 25],
        ]);
    }
}
