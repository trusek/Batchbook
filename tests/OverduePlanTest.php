<?php

namespace App\Tests;

use Symfony\Component\DomCrawler\Crawler;

/**
 * Plan zaległy: sam upływ czasu nie robi z planu wpisu zrobionego, więc po swoim dniu plan dalej wisi w planach,
 * wyróżniony, i nie udaje ostatniej czynności nastawu.
 */
final class OverduePlanTest extends AppWebTestCase
{
    public function testOverduePlanKeepsPlanTagAndLeadsUpcomingPlansHighlighted(): void
    {
        $this->addBatch('Wino z aronii');
        $this->addBatch('Piwo pszeniczne', 'beer');
        $this->openBatch('Piwo pszeniczne');
        $this->addEntry('zlać do butelek', '2026-03-18');
        $this->openBatch('Wino z aronii');
        $this->addEntry('sprawdzić Blg', '2026-03-16');

        $this->setNow('2026-03-17 09:00');
        $journal = $this->openBatch('Wino z aronii');
        $dashboard = $this->client->request('GET', '/');

        self::assertNotNull($this->entryWithNote($journal, 'sprawdzić Blg')->attr('data-entry-plan'));
        self::assertSame([
            ['sprawdzić Blg', true],
            ['zlać do butelek', false],
        ], $this->upcomingPlans($dashboard));
    }

    public function testBatchListShowsOverduePlanAsNextPlanHighlighted(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('sprawdzić Blg', '2026-03-16');
        $this->addEntry('zlać z osadu', '2026-03-20');

        $this->setNow('2026-03-17 09:00');
        $page = $this->client->request('GET', '/');

        self::assertSame('plan wczoraj', $this->sidebar($page)['Wino z aronii']['plan']);
        self::assertNotNull($this->sidebarItem($page, 'Wino z aronii')->filter('[data-batch-next-plan]')->attr('data-overdue'));
    }

    public function testNotOverduePlanIsNotHighlighted(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('sprawdzić Blg', '2026-03-16');

        $page = $this->client->request('GET', '/');

        self::assertNull($this->sidebarItem($page, 'Wino z aronii')->filter('[data-batch-next-plan]')->attr('data-overdue'));
        self::assertSame([['sprawdzić Blg', false]], $this->upcomingPlans($page));
    }

    public function testOverduePlanIsNeitherRecentActivityNorLastEntry(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('nastawione', '2026-03-10');
        $this->addEntry('sprawdzić Blg', '2026-03-16');

        $this->setNow('2026-03-17 09:00');
        $dashboard = $this->client->request('GET', '/');

        self::assertSame(['nastawione'], $this->notes($dashboard, 'Ostatnia aktywność'));
        self::assertSame(['Wino z aronii' => '10.03.2026'], $this->lastEntryDates($dashboard));
    }

    /**
     * @return list<array{string, bool}> notatka, czy wyróżniony jako zaległy
     */
    private function upcomingPlans(Crawler $dashboard): array
    {
        return $this->feedEntries($dashboard, 'Najbliższe plany')->each(static fn (Crawler $e): array => [
            trim($e->filter('[data-feed-note]')->text()),
            null !== $e->attr('data-overdue'),
        ]);
    }

    /**
     * @return list<string>
     */
    private function notes(Crawler $dashboard, string $heading): array
    {
        return $this->feedEntries($dashboard, $heading)->each(static fn (Crawler $e): string => trim($e->filter('[data-feed-note]')->text()));
    }

    private function feedEntries(Crawler $dashboard, string $heading): Crawler
    {
        return $dashboard->filter('main section')
            ->reduce(static fn (Crawler $s): bool => trim($s->filter('h2')->text()) === $heading)
            ->filter('[data-feed-entry]');
    }
}
