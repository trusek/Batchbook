<?php

namespace App\Tests;

use App\Controller\PlanToken;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;

/**
 * Done and Cancel next to a Plan: the Owner closes the plan from the journal or from the dashboard.
 */
final class PlanActionsTest extends AppWebTestCase
{
    use DashboardSections;

    public function testDoneBeforePlanDateMovesEntryToTodayAndOutOfPlans(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('rack off the lees', '2026-03-18');

        $this->client->submit($this->entryWithNote($this->client->getCrawler(), 'rack off the lees')->selectButton('Done')->form());

        self::assertResponseRedirects(null, 303);
        $journal = $this->client->followRedirect();
        self::assertSame([['15.03.2026', 'rack off the lees']], $this->journal($journal));
        self::assertNull($this->entryWithNote($journal, 'rack off the lees')->attr('data-entry-plan'));
        $dashboard = $this->client->request('GET', '/');
        self::assertSame([], $this->feedNotes($dashboard, 'Upcoming plans'));
        self::assertSame(['rack off the lees'], $this->feedNotes($dashboard, 'Recent activity'));
    }

    public function testDoneOnOverduePlanMovesEntryToToday(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('check Blg', '2026-03-16');

        $this->setNow('2026-03-19 09:00');
        $journal = $this->clickInJournal('check Blg', 'Done');

        self::assertSame([['19.03.2026', 'check Blg']], $this->journal($journal));
    }

    public function testCancelledPlanStaysInJournalStruckThroughAndLeavesPlans(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('rack off the lees', '2026-03-18');

        $journal = $this->clickInJournal('rack off the lees', 'Cancel');

        self::assertSame([['18.03.2026', 'rack off the lees']], $this->journal($journal));
        $entry = $this->entryWithNote($journal, 'rack off the lees');
        self::assertCount(1, $entry->filter('s [data-entry-note], [data-entry-note] s'), 'The note of a cancelled entry is struck through.');
        self::assertSame('cancelled', trim($entry->filter('[data-entry-cancelled]')->text()));
        self::assertNull($entry->attr('data-entry-plan'));
        $dashboard = $this->client->request('GET', '/');
        self::assertSame([], $this->feedNotes($dashboard, 'Upcoming plans'));
        self::assertSame([], $this->feedNotes($dashboard, 'Recent activity'));
        self::assertSame('', $this->sidebar($dashboard)['Chokeberry wine']['plan']);
    }

    public function testActionsOnDashboardReturnToDashboard(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('rack off the lees', '2026-03-18');
        $this->addEntry('check Blg', '2026-03-20');

        $this->clickInUpcomingPlans('rack off the lees', 'Done');
        self::assertResponseRedirects('/', 303);
        $dashboard = $this->client->followRedirect();
        self::assertSame(['rack off the lees'], $this->feedNotes($dashboard, 'Recent activity'));

        $this->clickInUpcomingPlans('check Blg', 'Cancel');
        self::assertResponseRedirects('/', 303);
        $dashboard = $this->client->followRedirect();
        self::assertSame([], $this->feedNotes($dashboard, 'Upcoming plans'));
        self::assertSame([
            ['20.03.2026', 'check Blg'],
            ['15.03.2026', 'rack off the lees'],
        ], $this->journal($this->openBatch('Chokeberry wine')));
    }

    public function testGuestSeesNoButtonsAndCannotClosePlan(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('rack off the lees', '2026-03-18');
        $this->addEntry('check Blg', '2026-03-20');
        $done = $this->journalButton('rack off the lees', 'Done');
        $cancel = $this->journalButton('rack off the lees', 'Cancel');
        $this->clickInJournal('check Blg', 'Cancel');

        $dashboard = $this->logOut();
        $journal = $this->openBatch('Chokeberry wine');

        self::assertCount(0, $dashboard->filter('main section')->selectButton('Done'));
        self::assertCount(0, $dashboard->filter('main section')->selectButton('Cancel'));
        self::assertCount(0, $journal->selectButton('Done'));
        self::assertCount(0, $journal->selectButton('Cancel'));
        $cancelled = $this->entryWithNote($journal, 'check Blg');
        self::assertCount(1, $cancelled->filter('[data-entry-cancelled]'));
        self::assertCount(1, $cancelled->filter('s [data-entry-note], [data-entry-note] s'), 'The Guest also sees the cancelled entry struck through.');

        foreach ([$done, $cancel] as $form) {
            $this->client->submit($form);
            self::assertResponseRedirects();
            $journal = $this->openBatch('Chokeberry wine');
            $plan = $this->entryWithNote($journal, 'rack off the lees');
            self::assertNotNull($plan->attr('data-entry-plan'));
            self::assertCount(0, $plan->filter('[data-entry-cancelled]'));
            self::assertSame(['18.03.2026', 'rack off the lees'], $this->journal($journal)[1]);
        }
    }

    public function testActionsWithoutValidCsrfTokenAreRejected(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('rack off the lees', '2026-03-18');

        foreach (['Done', 'Cancel'] as $button) {
            $this->client->submit($this->journalButton('rack off the lees', $button), [PlanToken::FIELD => 'bad-token']);
            self::assertResponseStatusCodeSame(403);
            $this->client->request('POST', $this->journalButton('rack off the lees', $button)->getUri());
            self::assertResponseStatusCodeSame(403);
        }

        $journal = $this->openBatch('Chokeberry wine');
        self::assertNotNull($this->entryWithNote($journal, 'rack off the lees')->attr('data-entry-plan'));
        self::assertSame([['18.03.2026', 'rack off the lees']], $this->journal($journal));
    }

    public function testActionsOnEntryThatIsNoLongerPlanChangeNothing(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('rack off the lees', '2026-03-18');
        $this->addEntry('check Blg', '2026-03-20');
        $staleCancel = $this->journalButton('rack off the lees', 'Cancel');
        $staleDone = $this->journalButton('check Blg', 'Done');
        $this->clickInJournal('rack off the lees', 'Done');
        $this->clickInJournal('check Blg', 'Cancel');

        $this->setNow('2026-03-17 09:00');
        $this->client->submit($staleCancel);
        $this->client->submit($staleDone);

        $journal = $this->openBatch('Chokeberry wine');
        self::assertSame([
            ['20.03.2026', 'check Blg'],
            ['15.03.2026', 'rack off the lees'],
        ], $this->journal($journal));
        self::assertCount(0, $this->entryWithNote($journal, 'rack off the lees')->filter('[data-entry-cancelled]'));
        self::assertCount(1, $this->entryWithNote($journal, 'check Blg')->filter('[data-entry-cancelled]'));
    }

    public function testActionsOnDeletedEntryShowBatchNotFoundPage(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('mistake', '2026-03-18');
        $done = $this->journalButton('mistake', 'Done');
        $cancel = $this->journalButton('mistake', 'Cancel');

        $this->deleteEntry('mistake');

        foreach ([$done, $cancel] as $form) {
            $this->client->submit($form);
            $this->assertBatchNotFoundPage();
        }
    }

    public function testButtonsAreOfferedOnlyNextToPlans(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('started', '2026-03-10');
        $this->addEntry('rack off the lees', '2026-03-18');
        $this->addEntry('check Blg', '2026-03-20');
        $this->addEntry('add nutrient', '2026-03-22');
        $this->clickInJournal('rack off the lees', 'Done');
        $journal = $this->clickInJournal('check Blg', 'Cancel');

        foreach (['started' => 0, 'rack off the lees' => 0, 'check Blg' => 0, 'add nutrient' => 1] as $note => $expected) {
            $entry = $this->entryWithNote($journal, $note);
            self::assertCount($expected, $entry->selectButton('Done'), $note);
            self::assertCount($expected, $entry->selectButton('Cancel'), $note);
        }
        $feeds = $this->client->request('GET', '/')->filter('main section');
        self::assertCount(1, $feeds->selectButton('Done'));
        self::assertCount(1, $feeds->selectButton('Cancel'));
    }

    private function journalButton(string $note, string $button): Form
    {
        return $this->entryWithNote($this->openBatch('Chokeberry wine'), $note)->selectButton($button)->form();
    }

    private function clickInJournal(string $note, string $button): Crawler
    {
        $this->client->submit($this->journalButton($note, $button));
        self::assertResponseRedirects(null, 303);

        return $this->client->followRedirect();
    }

    private function clickInUpcomingPlans(string $note, string $button): void
    {
        $dashboard = $this->client->request('GET', '/');
        $plan = $this->feedEntries($dashboard, 'Upcoming plans')
            ->reduce(static fn (Crawler $e): bool => self::feedNote($e) === $note);
        self::assertCount(1, $plan, sprintf('No plan "%s" on the dashboard.', $note));

        $this->client->submit($plan->selectButton($button)->form());
    }
}
