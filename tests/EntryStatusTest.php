<?php

namespace App\Tests;

use Symfony\Component\DomCrawler\Crawler;

/**
 * Status dodanego wpisu wynika z daty: dzisiejsza lub wcześniejsza to wpis zrobiony, późniejsza to Plan.
 */
final class EntryStatusTest extends AppWebTestCase
{
    public function testEntryInThreeDaysIsPlan(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');

        $crawler = $this->addEntry('sprawdzić Blg', '2026-03-18');

        self::assertSame(['sprawdzić Blg' => true], $this->planFlags($crawler));
    }

    public function testTodaysEntryIsDone(): void
    {
        $this->setNow('2026-03-15 00:05');
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');

        $crawler = $this->addEntry('zlać z osadu', '2026-03-15');

        self::assertSame(['zlać z osadu' => false], $this->planFlags($crawler));
        self::assertSame('', $this->sidebar($crawler)['Wino z aronii']['plan']);
        $dashboard = $this->client->request('GET', '/');
        self::assertSelectorTextContains('main', 'Nic nie zaplanowano.');
        self::assertStringContainsString('zlać z osadu', $dashboard->filter('main')->text());
    }

    public function testEarlierEntryIsDone(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');

        $crawler = $this->addEntry('nastawione', '2026-03-01');

        self::assertSame(['nastawione' => false], $this->planFlags($crawler));
        self::assertSame('', $this->sidebar($crawler)['Wino z aronii']['plan']);
    }

    public function testTomorrowsEntryIsPlanFromJustBeforeMidnight(): void
    {
        $this->setNow('2026-03-15 23:59');
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');

        $crawler = $this->addEntry('zlać z osadu', '2026-03-16');

        self::assertSame(['zlać z osadu' => true], $this->planFlags($crawler));
        self::assertSame('plan jutro', $this->sidebar($crawler)['Wino z aronii']['plan']);
    }

    /**
     * @return array<string, bool> notatka => czy wpis ma znacznik „plan”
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
