<?php

namespace App\Tests;

final class LastEntryDateTest extends AppWebTestCase
{
    public function testListShowsLatestEntryNotLaterThanTodaySkippingFutureEntries(): void
    {
        $this->addBatch('Wino z aronii', 'wine', '2026-03-01');
        $this->openBatch('Wino z aronii');
        $this->addEntry('nastawione', '2026-03-01');
        $this->addEntry('zlane z osadu', '2026-03-14');
        $this->addEntry('drożdże dodane', '2026-03-05');
        $this->addEntry('sprawdzić Blg', '2026-03-18');

        $crawler = $this->client->request('GET', '/');

        self::assertSame(['Wino z aronii' => '14.03.2026'], $this->lastEntryDates($crawler));
    }

    public function testBatchWithoutEntriesOrWithOnlyFutureEntriesHasEmptyLastEntryDate(): void
    {
        $this->addBatch('Piwo pszeniczne', 'beer', '2026-03-10');
        $this->addBatch('Miód z lipy', 'wine', '2026-03-05');
        $this->openBatch('Miód z lipy');
        $this->addEntry('sprawdzić Blg', '2026-03-16');

        $crawler = $this->client->request('GET', '/');

        self::assertSame(['Piwo pszeniczne' => '', 'Miód z lipy' => ''], $this->lastEntryDates($crawler));
    }

    public function testFutureEntryCountsOnItsDay(): void
    {
        $this->addBatch('Miód z lipy', 'wine', '2026-03-05');
        $this->openBatch('Miód z lipy');
        $this->addEntry('nastawione', '2026-03-05');
        $this->addEntry('sprawdzić Blg', '2026-03-18');

        $this->setNow('2026-03-18 09:00');
        $crawler = $this->client->request('GET', '/');

        self::assertSame(['Miód z lipy' => '18.03.2026'], $this->lastEntryDates($crawler));
    }
}
