<?php

namespace App\Tests;

use Symfony\Component\DomCrawler\Crawler;

/**
 * Dashboard (start screen): upcoming plans and recent activity from all batches.
 */
final class DashboardTest extends AppWebTestCase
{
    use DashboardSections;

    public function testShowsUpcomingPlansAscendingAndRecentActivityDescendingAcrossBatches(): void
    {
        $this->addBatch('Chokeberry wine', 'wine', '2026-03-01');
        $this->addBatch('Wheat beer', 'beer', '2026-03-12');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('started', '2026-03-01');
        $this->addEntry('check Blg', '2026-03-18');
        $this->addEntry('add nutrient', '2026-03-16');
        $this->openBatch('Wheat beer');
        $this->addEntry('pitched yeast', '2026-03-15');
        $this->addEntry('rack into bottles', '2026-03-20');
        $this->addEntry('mashing', '2026-03-12');

        $dashboard = $this->client->request('GET', '/');

        self::assertSame([
            ['16.03.2026', 'Chokeberry wine', 'add nutrient'],
            ['18.03.2026', 'Chokeberry wine', 'check Blg'],
            ['20.03.2026', 'Wheat beer', 'rack into bottles'],
        ], $this->feed($dashboard, 'Upcoming plans'));
        self::assertSame('2026-03-16', $this->feedEntries($dashboard, 'Upcoming plans')->filter('time')->attr('datetime'));
        self::assertSame([
            ['15.03.2026', 'Wheat beer', 'pitched yeast'],
            ['12.03.2026', 'Wheat beer', 'mashing'],
            ['01.03.2026', 'Chokeberry wine', 'started'],
        ], $this->feed($dashboard, 'Recent activity'));
    }

    public function testSkipsDeletedEntriesAndEntriesOfDeletedBatches(): void
    {
        $this->addBatch('Chokeberry wine', 'wine', '2026-03-01');
        $this->addBatch('Mistake', 'beer', '2026-03-10');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('started', '2026-03-01');
        $this->addEntry('wrong entry', '2026-03-14');
        $this->addEntry('wrong plan', '2026-03-17');
        $this->deleteEntry('wrong entry');
        $this->openBatch('Chokeberry wine');
        $this->deleteEntry('wrong plan');
        $this->openBatch('Mistake');
        $this->addEntry('entry of the mistake', '2026-03-13');
        $this->addEntry('plan of the mistake', '2026-03-19');
        $this->deleteBatch('Mistake');

        $dashboard = $this->client->request('GET', '/');

        self::assertSame([], $this->feed($dashboard, 'Upcoming plans'));
        self::assertSelectorTextContains('main', 'Nothing planned.');
        self::assertSame([['01.03.2026', 'Chokeberry wine', 'started']], $this->feed($dashboard, 'Recent activity'));
    }

    public function testPlanStaysPlanOnItsDay(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('check Blg', '2026-03-18');

        $this->setNow('2026-03-18 00:00');
        $dashboard = $this->client->request('GET', '/');

        self::assertSame([['18.03.2026', 'Chokeberry wine', 'check Blg']], $this->feed($dashboard, 'Upcoming plans'));
        self::assertSame([], $this->feed($dashboard, 'Recent activity'));
    }

    public function testMarksPlansButNotTodaysEntry(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('started', '2026-03-15');
        $this->addEntry('check Blg', '2026-03-16');

        $dashboard = $this->client->request('GET', '/');

        self::assertSame(['check Blg' => true], $this->planFlags($dashboard, 'Upcoming plans'));
        self::assertSame(['started' => false], $this->planFlags($dashboard, 'Recent activity'));
    }

    public function testBatchNameLeadsToBatchPage(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('started');

        $dashboard = $this->client->request('GET', '/');
        $this->client->click($this->feedEntries($dashboard, 'Recent activity')->selectLink('Chokeberry wine')->link());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Chokeberry wine');
    }

    public function testEmptyDashboardInvitesToAddFirstBatch(): void
    {
        $crawler = $this->client->request('GET', '/');

        self::assertSelectorTextContains('main', 'There are no batches yet');
        $this->client->click($crawler->filter('main')->selectLink('Add a batch')->link());
        self::assertSelectorTextContains('h1', 'New batch');
    }

    /**
     * @return list<array{string, string, string}> entry time, batch name, note
     */
    private function feed(Crawler $dashboard, string $heading): array
    {
        return $this->feedEntries($dashboard, $heading)->each(static fn (Crawler $e): array => [
            trim($e->filter('[data-feed-occurred-at]')->text()),
            trim($e->filter('[data-feed-batch]')->text()),
            self::feedNote($e),
        ]);
    }

    /**
     * @return array<string, bool> note => whether the entry is highlighted as a plan
     */
    private function planFlags(Crawler $dashboard, string $heading): array
    {
        $flags = [];
        $this->feedEntries($dashboard, $heading)->each(static function (Crawler $e) use (&$flags): void {
            $flags[self::feedNote($e)] = str_contains((string) $e->attr('class'), 'is-plan');
        });

        return $flags;
    }
}
