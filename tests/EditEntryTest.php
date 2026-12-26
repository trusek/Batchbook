<?php

namespace App\Tests;

final class EditEntryTest extends AppWebTestCase
{
    use EntryEditing;

    public function testEditedEntryMovesToItsPlaceInJournal(): void
    {
        $this->addBatch('Chokeberry wine', 'wine', '2026-03-01');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('started', '2026-03-01');
        $this->addEntry('racked off the lees', '2026-03-14');
        $this->addEntry('added sugar', '2026-03-08');

        $crawler = $this->editEntry('added sugar', [
            'entry_edit[occurredAt]' => '2026-03-14',
            'entry_edit[note]' => 'added 200 g of sugar',
        ]);

        self::assertSame([
            ['14.03.2026', 'added 200 g of sugar'],
            ['14.03.2026', 'racked off the lees'],
            ['01.03.2026', 'started'],
        ], $this->journal($crawler));
    }

    public function testEditReplacesEntryWithFormInItsTurboFrameAndSaveRefreshesJournal(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $page = $this->addEntry('racked off the lees', '2026-03-14');
        $entryFrame = $this->entryWithNote($page, 'racked off the lees')->closest('turbo-frame');
        self::assertNotNull($entryFrame);
        $frameId = $entryFrame->attr('id');

        $response = $this->openEntryEdit('racked off the lees');

        self::assertResponseIsSuccessful();
        $form = $response->filter(sprintf('turbo-frame[id="%s"] form[name="entry_edit"]', $frameId));
        self::assertCount(1, $form, 'The edit form should be in the frame of the entry.');
        self::assertSame('2026-03-14', $form->filter('[name="entry_edit[occurredAt]"]')->attr('value'));
        self::assertSame('racked off the lees', $form->filter('[name="entry_edit[note]"]')->text());
        $target = $form->attr('data-turbo-frame');
        self::assertNotNull($target, 'Saving should refresh the journal frame.');
        self::assertCount(1, $page->filter(sprintf('turbo-frame[id="%s"] [data-entry]', $target)));
    }

    /**
     * The full edit page (without JS or after a validation error) has one autofocus: in the note of the edited entry,
     * not in the quick entry form.
     */
    public function testEditPageFocusesOnlyEditedNote(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('racked off the lees', '2026-03-14');

        $page = $this->openEntryEdit('racked off the lees');

        $focused = $page->filter('[autofocus]');
        self::assertCount(1, $focused);
        self::assertSame('entry_edit[note]', $focused->attr('name'));

        $this->openBatch('Chokeberry wine');
        $page = $this->editEntryExpectingRejection('racked off the lees', ['entry_edit[note]' => '']);

        $focused = $page->filter('[autofocus]');
        self::assertCount(1, $focused);
        self::assertSame('entry_edit[note]', $focused->attr('name'));
    }

    /**
     * An edited note has as much room as a new one, so that the whole entry is visible on a phone (#74).
     */
    public function testEditNoteFieldShowsAtLeastFourRows(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('added nutrient', '2026-03-10');

        $page = $this->openEntryEdit('added nutrient');

        self::assertGreaterThanOrEqual(4, (int) $page->filter('textarea[name="entry_edit[note]"]')->attr('rows'));
    }

    public function testEditFormAsksOnlyForDate(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('added nutrient', '2026-03-10');

        $page = $this->openEntryEdit('added nutrient');

        self::assertSame('date', $page->filter('[name="entry_edit[occurredAt]"]')->attr('type'));
        self::assertSame('Edit entry from 10.03.2026', $page->filter('[data-entry-edit]')->attr('aria-label'));

        $this->client->submitForm('Save', ['entry_edit[occurredAt]' => '2026-03-11']);

        self::assertSame([['11.03.2026', 'added nutrient']], $this->journal($this->client->followRedirect()));
    }

    public function testBlankNoteIsRejectedWithErrorAtField(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('added nutrient', '2026-03-10');

        $crawler = $this->editEntryExpectingRejection('added nutrient', ['entry_edit[note]' => " \n "]);

        self::assertStringContainsString('Enter a note.', $crawler->filter('#entry_edit_note')->ancestors()->first()->text());
        self::assertSame([['10.03.2026', 'added nutrient']], $this->journal($this->openBatch('Chokeberry wine')));
    }

    public function testMissingDateIsRejectedWithErrorAtField(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('added nutrient', '2026-03-10');

        $crawler = $this->editEntryExpectingRejection('added nutrient', ['entry_edit[occurredAt]' => '']);

        self::assertStringContainsString('Enter the entry date.', $crawler->filter('#entry_edit_occurredAt')->ancestors()->first()->text());
        self::assertSame([['10.03.2026', 'added nutrient']], $this->journal($this->openBatch('Chokeberry wine')));
    }

    public function testRejectedEditShowsTypedValuesOnlyInFormFields(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('added nutrient', '2026-03-10');

        $page = $this->editEntryExpectingRejection('added nutrient', [
            'entry_edit[occurredAt]' => '',
            'entry_edit[status]' => 'cancelled',
            'entry_edit[note]' => 'added sugar',
        ]);

        self::assertSame('Edit entry from 10.03.2026', $page->filter('[data-entry-edit]')->attr('aria-label'));

        $values = $page->selectButton('Save')->form()->getValues();
        self::assertSame('', $values['entry_edit[occurredAt]']);
        self::assertSame('cancelled', $values['entry_edit[status]']);
        self::assertSame('added sugar', $values['entry_edit[note]']);
    }

    public function testEditingEntryOfDeletedBatchShowsBatchNotFoundPage(): void
    {
        $this->addBatch('Mistake');
        $this->openBatch('Mistake');
        $this->addEntry('entry');
        $editUrl = $this->entryWithNote($this->client->getCrawler(), 'entry')->selectLink('Edit entry')->link()->getUri();

        $this->deleteBatch('Mistake');

        $this->client->request('GET', $editUrl);
        $this->assertBatchNotFoundPage();
        $this->client->request('POST', $editUrl, ['entry_edit' => ['note' => 'after the deletion']]);
        $this->assertBatchNotFoundPage();
    }

    public function testEditingDeletedEntryShowsBatchNotFoundPage(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $page = $this->addEntry('mistake');
        $editUrl = $this->entryWithNote($page, 'mistake')->selectLink('Edit entry')->link()->getUri();

        $this->deleteEntry('mistake');

        $this->client->request('GET', $editUrl);
        $this->assertBatchNotFoundPage();
        $this->client->request('POST', $editUrl, ['entry_edit' => ['note' => 'correction']]);
        $this->assertBatchNotFoundPage();
    }
}
