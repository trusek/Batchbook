<?php

namespace App\Tests;

use App\Controller\PlanToken;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;

/**
 * Zrobione i Anuluj przy Planie: Właściciel zamyka plan z dziennika albo z pulpitu.
 */
final class PlanActionsTest extends AppWebTestCase
{
    use DashboardSections;

    public function testDoneBeforePlanDateMovesEntryToTodayAndOutOfPlans(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('zlać z osadu', '2026-03-18');

        $this->client->submit($this->entryWithNote($this->client->getCrawler(), 'zlać z osadu')->selectButton('Zrobione')->form());

        self::assertResponseRedirects(null, 303);
        $journal = $this->client->followRedirect();
        self::assertSame([['15.03.2026', 'zlać z osadu']], $this->journal($journal));
        self::assertNull($this->entryWithNote($journal, 'zlać z osadu')->attr('data-entry-plan'));
        $dashboard = $this->client->request('GET', '/');
        self::assertSame([], $this->feedNotes($dashboard, 'Najbliższe plany'));
        self::assertSame(['zlać z osadu'], $this->feedNotes($dashboard, 'Ostatnia aktywność'));
    }

    public function testDoneOnOverduePlanMovesEntryToToday(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('sprawdzić Blg', '2026-03-16');

        $this->setNow('2026-03-19 09:00');
        $journal = $this->clickInJournal('sprawdzić Blg', 'Zrobione');

        self::assertSame([['19.03.2026', 'sprawdzić Blg']], $this->journal($journal));
    }

    public function testCancelledPlanStaysInJournalStruckThroughAndLeavesPlans(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('zlać z osadu', '2026-03-18');

        $journal = $this->clickInJournal('zlać z osadu', 'Anuluj');

        self::assertSame([['18.03.2026', 'zlać z osadu']], $this->journal($journal));
        $entry = $this->entryWithNote($journal, 'zlać z osadu');
        self::assertCount(1, $entry->filter('s [data-entry-note], [data-entry-note] s'), 'Notatka anulowanego wpisu jest przekreślona.');
        self::assertSame('anulowany', trim($entry->filter('[data-entry-cancelled]')->text()));
        self::assertNull($entry->attr('data-entry-plan'));
        $dashboard = $this->client->request('GET', '/');
        self::assertSame([], $this->feedNotes($dashboard, 'Najbliższe plany'));
        self::assertSame([], $this->feedNotes($dashboard, 'Ostatnia aktywność'));
        self::assertSame('', $this->sidebar($dashboard)['Wino z aronii']['plan']);
    }

    public function testActionsOnDashboardReturnToDashboard(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('zlać z osadu', '2026-03-18');
        $this->addEntry('sprawdzić Blg', '2026-03-20');

        $this->clickInUpcomingPlans('zlać z osadu', 'Zrobione');
        self::assertResponseRedirects('/', 303);
        $dashboard = $this->client->followRedirect();
        self::assertSame(['zlać z osadu'], $this->feedNotes($dashboard, 'Ostatnia aktywność'));

        $this->clickInUpcomingPlans('sprawdzić Blg', 'Anuluj');
        self::assertResponseRedirects('/', 303);
        $dashboard = $this->client->followRedirect();
        self::assertSame([], $this->feedNotes($dashboard, 'Najbliższe plany'));
        self::assertSame([
            ['20.03.2026', 'sprawdzić Blg'],
            ['15.03.2026', 'zlać z osadu'],
        ], $this->journal($this->openBatch('Wino z aronii')));
    }

    public function testGuestSeesNoButtonsAndCannotClosePlan(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('zlać z osadu', '2026-03-18');
        $this->addEntry('sprawdzić Blg', '2026-03-20');
        $done = $this->journalButton('zlać z osadu', 'Zrobione');
        $cancel = $this->journalButton('zlać z osadu', 'Anuluj');
        $this->clickInJournal('sprawdzić Blg', 'Anuluj');

        $dashboard = $this->logOut();
        $journal = $this->openBatch('Wino z aronii');

        self::assertCount(0, $dashboard->filter('main section')->selectButton('Zrobione'));
        self::assertCount(0, $dashboard->filter('main section')->selectButton('Anuluj'));
        self::assertCount(0, $journal->selectButton('Zrobione'));
        self::assertCount(0, $journal->selectButton('Anuluj'));
        $cancelled = $this->entryWithNote($journal, 'sprawdzić Blg');
        self::assertCount(1, $cancelled->filter('[data-entry-cancelled]'));
        self::assertCount(1, $cancelled->filter('s [data-entry-note], [data-entry-note] s'), 'Gość też widzi anulowany wpis przekreślony.');

        foreach ([$done, $cancel] as $form) {
            $this->client->submit($form);
            self::assertResponseRedirects();
            $journal = $this->openBatch('Wino z aronii');
            $plan = $this->entryWithNote($journal, 'zlać z osadu');
            self::assertNotNull($plan->attr('data-entry-plan'));
            self::assertCount(0, $plan->filter('[data-entry-cancelled]'));
            self::assertSame(['18.03.2026', 'zlać z osadu'], $this->journal($journal)[1]);
        }
    }

    public function testActionsWithoutValidCsrfTokenAreRejected(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('zlać z osadu', '2026-03-18');

        foreach (['Zrobione', 'Anuluj'] as $button) {
            $this->client->submit($this->journalButton('zlać z osadu', $button), [PlanToken::FIELD => 'zly-token']);
            self::assertResponseStatusCodeSame(403);
            $this->client->request('POST', $this->journalButton('zlać z osadu', $button)->getUri());
            self::assertResponseStatusCodeSame(403);
        }

        $journal = $this->openBatch('Wino z aronii');
        self::assertNotNull($this->entryWithNote($journal, 'zlać z osadu')->attr('data-entry-plan'));
        self::assertSame([['18.03.2026', 'zlać z osadu']], $this->journal($journal));
    }

    public function testActionsOnEntryThatIsNoLongerPlanChangeNothing(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('zlać z osadu', '2026-03-18');
        $this->addEntry('sprawdzić Blg', '2026-03-20');
        $staleCancel = $this->journalButton('zlać z osadu', 'Anuluj');
        $staleDone = $this->journalButton('sprawdzić Blg', 'Zrobione');
        $this->clickInJournal('zlać z osadu', 'Zrobione');
        $this->clickInJournal('sprawdzić Blg', 'Anuluj');

        $this->setNow('2026-03-17 09:00');
        $this->client->submit($staleCancel);
        $this->client->submit($staleDone);

        $journal = $this->openBatch('Wino z aronii');
        self::assertSame([
            ['20.03.2026', 'sprawdzić Blg'],
            ['15.03.2026', 'zlać z osadu'],
        ], $this->journal($journal));
        self::assertCount(0, $this->entryWithNote($journal, 'zlać z osadu')->filter('[data-entry-cancelled]'));
        self::assertCount(1, $this->entryWithNote($journal, 'sprawdzić Blg')->filter('[data-entry-cancelled]'));
    }

    public function testActionsOnDeletedEntryShowBatchNotFoundPage(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('pomyłka', '2026-03-18');
        $done = $this->journalButton('pomyłka', 'Zrobione');
        $cancel = $this->journalButton('pomyłka', 'Anuluj');

        $this->deleteEntry('pomyłka');

        foreach ([$done, $cancel] as $form) {
            $this->client->submit($form);
            $this->assertBatchNotFoundPage();
        }
    }

    public function testButtonsAreOfferedOnlyNextToPlans(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('nastawione', '2026-03-10');
        $this->addEntry('zlać z osadu', '2026-03-18');
        $this->addEntry('sprawdzić Blg', '2026-03-20');
        $this->addEntry('dodać pożywkę', '2026-03-22');
        $this->clickInJournal('zlać z osadu', 'Zrobione');
        $journal = $this->clickInJournal('sprawdzić Blg', 'Anuluj');

        foreach (['nastawione' => 0, 'zlać z osadu' => 0, 'sprawdzić Blg' => 0, 'dodać pożywkę' => 1] as $note => $expected) {
            $entry = $this->entryWithNote($journal, $note);
            self::assertCount($expected, $entry->selectButton('Zrobione'), $note);
            self::assertCount($expected, $entry->selectButton('Anuluj'), $note);
        }
        $feeds = $this->client->request('GET', '/')->filter('main section');
        self::assertCount(1, $feeds->selectButton('Zrobione'));
        self::assertCount(1, $feeds->selectButton('Anuluj'));
    }

    private function journalButton(string $note, string $button): Form
    {
        return $this->entryWithNote($this->openBatch('Wino z aronii'), $note)->selectButton($button)->form();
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
        $plan = $this->feedEntries($dashboard, 'Najbliższe plany')
            ->reduce(static fn (Crawler $e): bool => self::feedNote($e) === $note);
        self::assertCount(1, $plan, sprintf('Brak planu „%s” na pulpicie.', $note));

        $this->client->submit($plan->selectButton($button)->form());
    }
}
