<?php

namespace App\Tests;

use Symfony\Component\DomCrawler\Crawler;

/**
 * Status in entry editing: the Owner corrects a mistake, undoes a confirmation or restores a cancelled plan.
 * The status never changes on its own, and the date changes only when the Owner corrects it.
 */
final class EditEntryStatusTest extends AppWebTestCase
{
    use DashboardSections;
    use EntryEditing;

    public function testDoneEntryChangedToPlannedWithTomorrowsDateIsPlanAgain(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('racked off the lees', '2026-03-15');

        $journal = $this->editEntry('racked off the lees', [
            'entry_edit[status]' => 'planned',
            'entry_edit[occurredAt]' => '2026-03-16',
        ]);

        self::assertSame([['16.03.2026', 'racked off the lees']], $this->journal($journal));
        self::assertSame('plan', trim($this->entryWithNote($journal, 'racked off the lees')->filter('.plan-tag')->text()));
        self::assertSame([['racked off the lees', false]], $this->upcomingPlans($this->client->request('GET', '/')));
    }

    public function testCancelledPlanChangedToPlannedReturnsToPlansOnItsDate(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('rack off the lees', '2026-03-18');
        $this->client->submit($this->entryWithNote($this->client->getCrawler(), 'rack off the lees')->selectButton('Cancel')->form());
        $this->client->followRedirect();

        $journal = $this->editEntry('rack off the lees', ['entry_edit[status]' => 'planned']);

        self::assertSame([['18.03.2026', 'rack off the lees']], $this->journal($journal));
        $entry = $this->entryWithNote($journal, 'rack off the lees');
        self::assertNotNull($entry->attr('data-entry-plan'));
        self::assertCount(0, $entry->filter('[data-entry-cancelled]'));
        self::assertSame([['rack off the lees', false]], $this->upcomingPlans($this->client->request('GET', '/')));
    }

    public function testChangingOnlyStatusKeepsEntryDate(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('added nutrient', '2026-03-10');

        $page = $this->openEntryEdit('added nutrient');
        self::assertSame('done', trim($page->filter('#entry_edit_status option[selected]')->text()));
        $this->client->submitForm('Save', ['entry_edit[status]' => 'cancelled']);
        $journal = $this->client->followRedirect();

        self::assertSame([['10.03.2026', 'added nutrient']], $this->journal($journal));
        self::assertCount(1, $this->entryWithNote($journal, 'added nutrient')->filter('[data-entry-cancelled]'));
    }

    public function testPlannedWithYesterdaysDateIsSavedAsOverduePlan(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('check Blg', '2026-03-15');

        $journal = $this->editEntry('check Blg', [
            'entry_edit[status]' => 'planned',
            'entry_edit[occurredAt]' => '2026-03-14',
        ]);

        self::assertSame([['14.03.2026', 'check Blg']], $this->journal($journal));
        self::assertNotNull($this->entryWithNote($journal, 'check Blg')->attr('data-overdue'));
        self::assertSame([['check Blg', true]], $this->upcomingPlans($this->client->request('GET', '/')));
    }

    public function testAddFormHasNoStatusField(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('added nutrient', '2026-03-10');

        $page = $this->openEntryEdit('added nutrient');

        self::assertCount(1, $page->filter('form[name="entry"]'));
        self::assertCount(0, $page->filter('form[name="entry"] [name*="status"]'));
    }

    public function testEditFormOffersPlannedDoneAndCancelledStatus(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('added nutrient', '2026-03-10');

        $page = $this->openEntryEdit('added nutrient');

        self::assertSame('Entry status', trim($page->filter('label[for="entry_edit_status"]')->text()));
        self::assertSame(
            ['planned', 'done', 'cancelled'],
            $page->filter('form[name="entry_edit"] select[name="entry_edit[status]"] option')->each(static fn (Crawler $o): string => trim($o->text())),
        );
    }

    public function testCancelledWithTomorrowsDateIsSaved(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('racked off the lees', '2026-03-10');

        $journal = $this->editEntry('racked off the lees', [
            'entry_edit[status]' => 'cancelled',
            'entry_edit[occurredAt]' => '2026-03-16',
        ]);

        self::assertSame([['16.03.2026', 'racked off the lees']], $this->journal($journal));
        $entry = $this->entryWithNote($journal, 'racked off the lees');
        self::assertCount(1, $entry->filter('[data-entry-cancelled]'));
        self::assertNull($entry->attr('data-entry-plan'));
        self::assertSame([], $this->upcomingPlans($this->client->request('GET', '/')));
    }

    public function testDoneWithTomorrowsDateIsRejectedSuggestingPlannedStatus(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('racked off the lees', '2026-03-10');

        $form = $this->editEntryExpectingRejection('racked off the lees', ['entry_edit[occurredAt]' => '2026-03-16']);

        self::assertStringContainsString(
            'change the status to planned',
            $form->filter('#entry_edit_status')->ancestors()->first()->text(),
        );
        self::assertSame('done', trim($form->filter('#entry_edit_status option[selected]')->text()), 'The status does not switch on its own.');
        $journal = $this->openBatch('Chokeberry wine');
        self::assertSame([['10.03.2026', 'racked off the lees']], $this->journal($journal));
        self::assertNull($this->entryWithNote($journal, 'racked off the lees')->attr('data-entry-plan'));
    }
}
