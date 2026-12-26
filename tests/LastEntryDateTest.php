<?php

namespace App\Tests;

final class LastEntryDateTest extends AppWebTestCase
{
    public function testListShowsLatestDoneEntrySkippingPlans(): void
    {
        $this->addBatch('Chokeberry wine', 'wine', '2026-03-01');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('started', '2026-03-01');
        $this->addEntry('racked off the lees', '2026-03-14');
        $this->addEntry('yeast added', '2026-03-05');
        $this->addEntry('check Blg', '2026-03-18');

        $crawler = $this->client->request('GET', '/');

        self::assertSame(['Chokeberry wine' => '14.03.2026'], $this->lastEntryDates($crawler));
    }

    public function testBatchWithoutEntriesOrWithOnlyPlansHasEmptyLastEntryDate(): void
    {
        $this->addBatch('Wheat beer', 'beer', '2026-03-10');
        $this->addBatch('Linden mead', 'wine', '2026-03-05');
        $this->openBatch('Linden mead');
        $this->addEntry('check Blg', '2026-03-16');

        $crawler = $this->client->request('GET', '/');

        self::assertSame(['Wheat beer' => '', 'Linden mead' => ''], $this->lastEntryDates($crawler));
    }

    public function testPlanDoesNotCountOnItsDay(): void
    {
        $this->addBatch('Linden mead', 'wine', '2026-03-05');
        $this->openBatch('Linden mead');
        $this->addEntry('started', '2026-03-05');
        $this->addEntry('check Blg', '2026-03-18');

        $this->setNow('2026-03-18 09:00');
        $crawler = $this->client->request('GET', '/');

        self::assertSame(['Linden mead' => '05.03.2026'], $this->lastEntryDates($crawler));
    }
}
