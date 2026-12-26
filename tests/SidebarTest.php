<?php

namespace App\Tests;

/**
 * The sidebar with batches: on every page, relative dates counted in calendar days from the clock,
 * the full date in the datetime and title attributes.
 */
final class SidebarTest extends AppWebTestCase
{
    public function testShowsTypeAndRelativeDatesWithFullDatesInTimeElements(): void
    {
        $this->addBatch('Chokeberry wine', 'wine', '2026-02-19');
        $this->addBatch('Christmas beer', 'beer', '2026-03-18');
        $this->addBatch('Mead without a date', 'wine', '');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('racked off the lees', '2026-03-14');
        $this->addEntry('check Blg', '2026-03-19');
        $this->addEntry('rack again', '2026-03-25');
        $this->openBatch('Christmas beer');
        $this->addEntry('buy malt', '2026-03-12');

        $page = $this->client->request('GET', '/');

        self::assertSame([
            'Christmas beer' => ['type' => 'Beer', 'start' => 'starts in 3 days', 'last' => '3 days ago', 'plan' => ''],
            'Mead without a date' => ['type' => 'Wine', 'start' => 'no start date', 'last' => 'no entries', 'plan' => ''],
            'Chokeberry wine' => ['type' => 'Wine', 'start' => 'day 25', 'last' => 'yesterday', 'plan' => 'plan in 4 days'],
        ], $this->sidebar($page));

        $wine = $this->sidebarItem($page, 'Chokeberry wine');
        self::assertSame('2026-02-19', $wine->filter('time[data-batch-start-date]')->attr('datetime'));
        self::assertSame('19.02.2026', $wine->filter('time[data-batch-start-date]')->attr('title'));
        self::assertSame('2026-03-14', $wine->filter('time[data-batch-last-entry-at]')->attr('datetime'));
        self::assertSame('14.03.2026', $wine->filter('time[data-batch-last-entry-at]')->attr('title'));
        self::assertSame('2026-03-19', $wine->filter('time[data-batch-next-plan]')->attr('datetime'));
        self::assertSame('19.03.2026', $wine->filter('time[data-batch-next-plan]')->attr('title'));
    }

    public function testRelativeDatesCountCalendarDays(): void
    {
        $this->setNow('2026-03-15 00:05');
        $this->addBatch('Chokeberry wine', 'wine', '2026-03-15');
        $this->addBatch('Beer', 'beer', '2026-03-16');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('yesterday', '2026-03-14');
        $this->addEntry('tomorrow', '2026-03-16');
        $this->openBatch('Beer');
        $this->addEntry('today', '2026-03-15');

        $sidebar = $this->sidebar($this->client->request('GET', '/'));

        self::assertSame(['type' => 'Wine', 'start' => 'day 1', 'last' => 'yesterday', 'plan' => 'plan tomorrow'], $sidebar['Chokeberry wine']);
        self::assertSame(['type' => 'Beer', 'start' => 'starts tomorrow', 'last' => 'today', 'plan' => ''], $sidebar['Beer']);
    }

    public function testNextPlanSkipsDeletedEntries(): void
    {
        $this->addBatch('Chokeberry wine', 'wine', '2026-03-01');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('called-off plan', '2026-03-16');
        $this->addEntry('right plan', '2026-03-20');
        $this->deleteEntry('called-off plan');

        $sidebar = $this->sidebar($this->client->request('GET', '/'));

        self::assertSame('plan in 5 days', $sidebar['Chokeberry wine']['plan']);
    }

    public function testEntriesOfDeletedBatchAppearNeitherInSidebarNorOnDashboard(): void
    {
        $this->addBatch('Chokeberry wine', 'wine', '2026-03-01');
        $this->addBatch('Mistake', 'beer', '2026-03-10');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('started', '2026-03-01');
        $this->openBatch('Mistake');
        $this->addEntry('entry of the mistake', '2026-03-14');
        $this->addEntry('plan of the mistake', '2026-03-16');
        $this->deleteBatch('Mistake');

        $dashboard = $this->client->request('GET', '/');
        $sidebar = $this->sidebar($dashboard);

        self::assertSame(['Chokeberry wine'], array_keys($sidebar));
        self::assertSame('', $sidebar['Chokeberry wine']['plan']);
        self::assertStringNotContainsString('mistake', $dashboard->filter('main')->text());
    }

    public function testIsOnEveryPageAndMarksCurrentBatch(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->addBatch('Wheat beer', 'beer');

        foreach (['/', '/batches/new'] as $url) {
            $page = $this->client->request('GET', $url);
            self::assertSame(['Wheat beer', 'Chokeberry wine'], array_column($this->batchRows($page), 0), $url);
        }

        $page = $this->openBatch('Chokeberry wine');
        self::assertCount(2, $page->filter('[data-batch]'));
        self::assertSame('page', $this->sidebarItem($page, 'Chokeberry wine')->filter('a')->attr('aria-current'));
        self::assertNull($this->sidebarItem($page, 'Wheat beer')->filter('a')->attr('aria-current'));

        $edit = $this->client->clickLink('Edit batch');
        self::assertCount(2, $edit->filter('[data-batch]'));
        self::assertSame('page', $this->sidebarItem($edit, 'Chokeberry wine')->filter('a')->attr('aria-current'));
    }

    public function testSidebarOffersNewBatchLink(): void
    {
        $page = $this->client->request('GET', '/');

        $this->client->click($page->filter('aside')->selectLink('New batch')->link());

        self::assertSelectorTextContains('h1', 'New batch');
    }
}
