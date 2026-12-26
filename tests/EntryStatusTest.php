<?php

namespace App\Tests;

use Symfony\Component\DomCrawler\Crawler;

/**
 * The status of an added entry follows from its date: today's or earlier is a done entry, later is a Plan.
 */
final class EntryStatusTest extends AppWebTestCase
{
    public function testEntryInThreeDaysIsPlan(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');

        $crawler = $this->addEntry('check Blg', '2026-03-18');

        self::assertSame(['check Blg' => true], $this->planFlags($crawler));
    }

    public function testTodaysEntryIsDone(): void
    {
        $this->setNow('2026-03-15 00:05');
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');

        $crawler = $this->addEntry('rack off the lees', '2026-03-15');

        self::assertSame(['rack off the lees' => false], $this->planFlags($crawler));
        self::assertSame('', $this->sidebar($crawler)['Chokeberry wine']['plan']);
        $dashboard = $this->client->request('GET', '/');
        self::assertSelectorTextContains('main', 'Nothing planned.');
        self::assertStringContainsString('rack off the lees', $dashboard->filter('main')->text());
    }

    public function testEarlierEntryIsDone(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');

        $crawler = $this->addEntry('started', '2026-03-01');

        self::assertSame(['started' => false], $this->planFlags($crawler));
        self::assertSame('', $this->sidebar($crawler)['Chokeberry wine']['plan']);
    }

    public function testTomorrowsEntryIsPlanFromJustBeforeMidnight(): void
    {
        $this->setNow('2026-03-15 23:59');
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');

        $crawler = $this->addEntry('rack off the lees', '2026-03-16');

        self::assertSame(['rack off the lees' => true], $this->planFlags($crawler));
        self::assertSame('plan tomorrow', $this->sidebar($crawler)['Chokeberry wine']['plan']);
    }

    /**
     * @return array<string, bool> note => whether the entry has the "plan" tag
     */
    private function planFlags(Crawler $crawler): array
    {
        $flags = [];
        $crawler->filter('[data-entry]')->each(static function (Crawler $entry) use (&$flags): void {
            $flags[trim($entry->filter('[data-entry-note]')->text())] = null !== $entry->attr('data-entry-plan');
        });

        return $flags;
    }
}
