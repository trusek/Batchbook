<?php

namespace App\Tests;

/**
 * Overdue Plan: the mere passage of time does not turn a plan into a done entry, so after its day the plan still hangs
 * among the plans, highlighted, and does not pose as the latest activity of the batch.
 */
final class OverduePlanTest extends AppWebTestCase
{
    use DashboardSections;

    public function testOverduePlanKeepsPlanTagAndLeadsUpcomingPlansHighlighted(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->addBatch('Wheat beer', 'beer');
        $this->openBatch('Wheat beer');
        $this->addEntry('rack into bottles', '2026-03-18');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('check Blg', '2026-03-16');

        $this->setNow('2026-03-17 09:00');
        $journal = $this->openBatch('Chokeberry wine');
        $dashboard = $this->client->request('GET', '/');

        self::assertNotNull($this->entryWithNote($journal, 'check Blg')->attr('data-entry-plan'));
        self::assertSame([
            ['check Blg', true],
            ['rack into bottles', false],
        ], $this->upcomingPlans($dashboard));
    }

    public function testBatchListShowsOverduePlanAsNextPlanHighlighted(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('check Blg', '2026-03-16');
        $this->addEntry('rack off the lees', '2026-03-20');

        $this->setNow('2026-03-17 09:00');
        $page = $this->client->request('GET', '/');

        self::assertSame('plan yesterday', $this->sidebar($page)['Chokeberry wine']['plan']);
        self::assertNotNull($this->sidebarItem($page, 'Chokeberry wine')->filter('[data-batch-next-plan]')->attr('data-overdue'));
    }

    public function testNotOverduePlanIsNotHighlighted(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('check Blg', '2026-03-16');

        $page = $this->client->request('GET', '/');

        self::assertNull($this->sidebarItem($page, 'Chokeberry wine')->filter('[data-batch-next-plan]')->attr('data-overdue'));
        self::assertSame([['check Blg', false]], $this->upcomingPlans($page));
    }

    public function testOverduePlanIsNeitherRecentActivityNorLastEntry(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('started', '2026-03-10');
        $this->addEntry('check Blg', '2026-03-16');

        $this->setNow('2026-03-17 09:00');
        $dashboard = $this->client->request('GET', '/');

        self::assertSame(['started'], $this->feedNotes($dashboard, 'Recent activity'));
        self::assertSame(['Chokeberry wine' => '10.03.2026'], $this->lastEntryDates($dashboard));
    }
}
