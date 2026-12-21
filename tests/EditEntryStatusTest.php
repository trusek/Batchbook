<?php

namespace App\Tests;

use Symfony\Component\DomCrawler\Crawler;

/**
 * Status w edycji wpisu: Właściciel poprawia pomyłkę, cofa zatwierdzenie albo przywraca anulowany plan.
 * Status nigdy nie zmienia się sam, a data zmienia się tylko wtedy, gdy Właściciel ją poprawi.
 */
final class EditEntryStatusTest extends AppWebTestCase
{
    public function testDoneEntryChangedToPlannedWithTomorrowsDateIsPlanAgain(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('zlano z osadu', '2026-03-15');

        $journal = $this->editEntry('zlano z osadu', [
            'entry_edit[status]' => 'planned',
            'entry_edit[occurredAt]' => '2026-03-16',
        ]);

        self::assertSame([['16.03.2026', 'zlano z osadu']], $this->journal($journal));
        self::assertSame('plan', trim($this->entryWithNote($journal, 'zlano z osadu')->filter('.plan-tag')->text()));
        self::assertSame([['zlano z osadu', false]], $this->upcomingPlans($this->client->request('GET', '/')));
    }

    public function testCancelledPlanChangedToPlannedReturnsToPlansOnItsDate(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('zlać z osadu', '2026-03-18');
        $this->client->submit($this->entryWithNote($this->client->getCrawler(), 'zlać z osadu')->selectButton('Anuluj')->form());
        $this->client->followRedirect();

        $journal = $this->editEntry('zlać z osadu', ['entry_edit[status]' => 'planned']);

        self::assertSame([['18.03.2026', 'zlać z osadu']], $this->journal($journal));
        $entry = $this->entryWithNote($journal, 'zlać z osadu');
        self::assertNotNull($entry->attr('data-entry-plan'));
        self::assertCount(0, $entry->filter('[data-entry-cancelled]'));
        self::assertSame([['zlać z osadu', false]], $this->upcomingPlans($this->client->request('GET', '/')));
    }

    public function testChangingOnlyStatusKeepsEntryDate(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('dodano pożywkę', '2026-03-10');

        $page = $this->openEntryEdit('dodano pożywkę');
        self::assertSame('zrobiony', trim($page->filter('#entry_edit_status option[selected]')->text()));
        $this->client->submitForm('Zapisz', ['entry_edit[status]' => 'cancelled']);
        $journal = $this->client->followRedirect();

        self::assertSame([['10.03.2026', 'dodano pożywkę']], $this->journal($journal));
        self::assertCount(1, $this->entryWithNote($journal, 'dodano pożywkę')->filter('[data-entry-cancelled]'));
    }

    public function testPlannedWithYesterdaysDateIsSavedAsOverduePlan(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('sprawdzić Blg', '2026-03-15');

        $journal = $this->editEntry('sprawdzić Blg', [
            'entry_edit[status]' => 'planned',
            'entry_edit[occurredAt]' => '2026-03-14',
        ]);

        self::assertSame([['14.03.2026', 'sprawdzić Blg']], $this->journal($journal));
        self::assertNotNull($this->entryWithNote($journal, 'sprawdzić Blg')->attr('data-overdue'));
        self::assertSame([['sprawdzić Blg', true]], $this->upcomingPlans($this->client->request('GET', '/')));
    }

    public function testAddFormHasNoStatusField(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('dodano pożywkę', '2026-03-10');

        $page = $this->openEntryEdit('dodano pożywkę');

        self::assertCount(1, $page->filter('form[name="entry"]'));
        self::assertCount(0, $page->filter('form[name="entry"] [name*="status"]'));
    }

    public function testEditFormOffersPlannedDoneAndCancelledStatus(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('dodano pożywkę', '2026-03-10');

        $page = $this->openEntryEdit('dodano pożywkę');

        self::assertSame('Status wpisu', trim($page->filter('label[for="entry_edit_status"]')->text()));
        self::assertSame(
            ['zaplanowany', 'zrobiony', 'anulowany'],
            $page->filter('form[name="entry_edit"] select[name="entry_edit[status]"] option')->each(static fn (Crawler $o): string => trim($o->text())),
        );
    }

    public function testCancelledWithTomorrowsDateIsSaved(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('zlano z osadu', '2026-03-10');

        $journal = $this->editEntry('zlano z osadu', [
            'entry_edit[status]' => 'cancelled',
            'entry_edit[occurredAt]' => '2026-03-16',
        ]);

        self::assertSame([['16.03.2026', 'zlano z osadu']], $this->journal($journal));
        $entry = $this->entryWithNote($journal, 'zlano z osadu');
        self::assertCount(1, $entry->filter('[data-entry-cancelled]'));
        self::assertNull($entry->attr('data-entry-plan'));
        self::assertSame([], $this->upcomingPlans($this->client->request('GET', '/')));
    }

    public function testDoneWithTomorrowsDateIsRejectedSuggestingPlannedStatus(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('zlano z osadu', '2026-03-10');

        $form = $this->editEntry('zlano z osadu', ['entry_edit[occurredAt]' => '2026-03-16']);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString(
            'zmień status na zaplanowany',
            $form->filter('#entry_edit_status')->ancestors()->first()->text(),
        );
        self::assertSame('zrobiony', trim($form->filter('#entry_edit_status option[selected]')->text()), 'Status nie przełącza się sam.');
        $journal = $this->openBatch('Wino z aronii');
        self::assertSame([['10.03.2026', 'zlano z osadu']], $this->journal($journal));
        self::assertNull($this->entryWithNote($journal, 'zlano z osadu')->attr('data-entry-plan'));
    }

    /**
     * @return list<array{string, bool}> notatka, czy wyróżniony jako zaległy
     */
    private function upcomingPlans(Crawler $dashboard): array
    {
        return $dashboard->filter('main section')
            ->reduce(static fn (Crawler $s): bool => trim($s->filter('h2')->text()) === 'Najbliższe plany')
            ->filter('[data-feed-entry]')
            ->each(static fn (Crawler $e): array => [
                trim($e->filter('[data-feed-note]')->text()),
                null !== $e->attr('data-overdue'),
            ]);
    }
}
