<?php

namespace App\Tests;

use Symfony\Component\DomCrawler\Crawler;

final class FutureEntryTest extends AppWebTestCase
{
    public function testEntryInThreeDaysIsMarkedAsFuture(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');

        $crawler = $this->addEntry('sprawdzić Blg', '2026-03-18');

        self::assertSame(['sprawdzić Blg' => true], $this->futureFlags($crawler));
    }

    public function testTodaysEntryBelongsToJournalNotToPlan(): void
    {
        $this->setNow('2026-03-15 00:05');
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');

        $crawler = $this->addEntry('zlać z osadu', '2026-03-15');

        self::assertSame(['zlać z osadu' => false], $this->futureFlags($crawler));
        self::assertSame('', $this->sidebar($crawler)['Wino z aronii']['plan']);
        $dashboard = $this->client->request('GET', '/');
        self::assertSelectorTextContains('main', 'Nic nie zaplanowano.');
        self::assertStringContainsString('zlać z osadu', $dashboard->filter('main')->text());
    }

    public function testTomorrowsEntryIsFutureFromJustBeforeMidnight(): void
    {
        $this->setNow('2026-03-15 23:59');
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');

        $crawler = $this->addEntry('zlać z osadu', '2026-03-16');

        self::assertSame(['zlać z osadu' => true], $this->futureFlags($crawler));
        self::assertSame('plan jutro', $this->sidebar($crawler)['Wino z aronii']['plan']);
    }

    /**
     * @return array<string, bool> notatka => czy wpis ma znacznik wpisu przyszłego
     */
    private function futureFlags(Crawler $crawler): array
    {
        $flags = [];
        $crawler->filter('[data-entry]')->each(static function (Crawler $entry) use (&$flags): void {
            $flags[trim($entry->filter('[data-entry-note]')->text())] = null !== $entry->attr('data-entry-future');
        });

        return $flags;
    }
}
