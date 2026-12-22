<?php

namespace App\Tests;

final class EditEntryTest extends AppWebTestCase
{
    use EntryEditing;

    public function testEditedEntryMovesToItsPlaceInJournal(): void
    {
        $this->addBatch('Wino z aronii', 'wine', '2026-03-01');
        $this->openBatch('Wino z aronii');
        $this->addEntry('nastawiono', '2026-03-01');
        $this->addEntry('zlano znad osadu', '2026-03-14');
        $this->addEntry('dodano cukier', '2026-03-08');

        $crawler = $this->editEntry('dodano cukier', [
            'entry_edit[occurredAt]' => '2026-03-14',
            'entry_edit[note]' => 'dodano 200 g cukru',
        ]);

        self::assertSame([
            ['14.03.2026', 'dodano 200 g cukru'],
            ['14.03.2026', 'zlano znad osadu'],
            ['01.03.2026', 'nastawiono'],
        ], $this->journal($crawler));
    }

    public function testEditReplacesEntryWithFormInItsTurboFrameAndSaveRefreshesJournal(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $page = $this->addEntry('zlano znad osadu', '2026-03-14');
        $entryFrame = $this->entryWithNote($page, 'zlano znad osadu')->closest('turbo-frame');
        self::assertNotNull($entryFrame);
        $frameId = $entryFrame->attr('id');

        $response = $this->openEntryEdit('zlano znad osadu');

        self::assertResponseIsSuccessful();
        $form = $response->filter(sprintf('turbo-frame[id="%s"] form[name="entry_edit"]', $frameId));
        self::assertCount(1, $form, 'Formularz edycji powinien być w ramce wpisu.');
        self::assertSame('2026-03-14', $form->filter('[name="entry_edit[occurredAt]"]')->attr('value'));
        self::assertSame('zlano znad osadu', $form->filter('[name="entry_edit[note]"]')->text());
        $target = $form->attr('data-turbo-frame');
        self::assertNotNull($target, 'Zapis powinien odświeżać ramkę dziennika.');
        self::assertCount(1, $page->filter(sprintf('turbo-frame[id="%s"] [data-entry]', $target)));
    }

    /**
     * Pełna strona edycji (bez JS lub po błędzie walidacji) ma jeden autofocus: w notatce edytowanego wpisu,
     * a nie w formularzu szybkiego wpisu.
     */
    public function testEditPageFocusesOnlyEditedNote(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('zlano znad osadu', '2026-03-14');

        $page = $this->openEntryEdit('zlano znad osadu');

        $focused = $page->filter('[autofocus]');
        self::assertCount(1, $focused);
        self::assertSame('entry_edit[note]', $focused->attr('name'));

        $this->openBatch('Wino z aronii');
        $page = $this->editEntryExpectingRejection('zlano znad osadu', ['entry_edit[note]' => '']);

        $focused = $page->filter('[autofocus]');
        self::assertCount(1, $focused);
        self::assertSame('entry_edit[note]', $focused->attr('name'));
    }

    /**
     * Edytowana notatka ma tyle samo miejsca co nowa, żeby na telefonie było widać cały wpis (#74).
     */
    public function testEditNoteFieldShowsAtLeastFourRows(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('dodano pożywkę', '2026-03-10');

        $page = $this->openEntryEdit('dodano pożywkę');

        self::assertGreaterThanOrEqual(4, (int) $page->filter('textarea[name="entry_edit[note]"]')->attr('rows'));
    }

    public function testEditFormAsksOnlyForDate(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('dodano pożywkę', '2026-03-10');

        $page = $this->openEntryEdit('dodano pożywkę');

        self::assertSame('date', $page->filter('[name="entry_edit[occurredAt]"]')->attr('type'));
        self::assertSame('Edycja wpisu z 10.03.2026', $page->filter('[data-entry-edit]')->attr('aria-label'));

        $this->client->submitForm('Zapisz', ['entry_edit[occurredAt]' => '2026-03-11']);

        self::assertSame([['11.03.2026', 'dodano pożywkę']], $this->journal($this->client->followRedirect()));
    }

    public function testBlankNoteIsRejectedWithErrorAtField(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('dodano pożywkę', '2026-03-10');

        $crawler = $this->editEntryExpectingRejection('dodano pożywkę', ['entry_edit[note]' => " \n "]);

        self::assertStringContainsString('Wpisz notatkę.', $crawler->filter('#entry_edit_note')->ancestors()->first()->text());
        self::assertSame([['10.03.2026', 'dodano pożywkę']], $this->journal($this->openBatch('Wino z aronii')));
    }

    public function testMissingDateIsRejectedWithErrorAtField(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('dodano pożywkę', '2026-03-10');

        $crawler = $this->editEntryExpectingRejection('dodano pożywkę', ['entry_edit[occurredAt]' => '']);

        self::assertStringContainsString('Podaj datę wpisu.', $crawler->filter('#entry_edit_occurredAt')->ancestors()->first()->text());
        self::assertSame([['10.03.2026', 'dodano pożywkę']], $this->journal($this->openBatch('Wino z aronii')));
    }

    public function testRejectedEditShowsTypedValuesOnlyInFormFields(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $this->addEntry('dodano pożywkę', '2026-03-10');

        $page = $this->editEntryExpectingRejection('dodano pożywkę', [
            'entry_edit[occurredAt]' => '',
            'entry_edit[status]' => 'cancelled',
            'entry_edit[note]' => 'dodano cukier',
        ]);

        self::assertSame('Edycja wpisu z 10.03.2026', $page->filter('[data-entry-edit]')->attr('aria-label'));

        $values = $page->selectButton('Zapisz')->form()->getValues();
        self::assertSame('', $values['entry_edit[occurredAt]']);
        self::assertSame('cancelled', $values['entry_edit[status]']);
        self::assertSame('dodano cukier', $values['entry_edit[note]']);
    }

    public function testEditingEntryOfDeletedBatchShowsBatchNotFoundPage(): void
    {
        $this->addBatch('Pomyłka');
        $this->openBatch('Pomyłka');
        $this->addEntry('wpis');
        $editUrl = $this->entryWithNote($this->client->getCrawler(), 'wpis')->selectLink('Edytuj wpis')->link()->getUri();

        $this->deleteBatch('Pomyłka');

        $this->client->request('GET', $editUrl);
        $this->assertBatchNotFoundPage();
        $this->client->request('POST', $editUrl, ['entry_edit' => ['note' => 'po usunięciu']]);
        $this->assertBatchNotFoundPage();
    }

    public function testEditingDeletedEntryShowsBatchNotFoundPage(): void
    {
        $this->addBatch('Wino z aronii');
        $this->openBatch('Wino z aronii');
        $page = $this->addEntry('pomyłka');
        $editUrl = $this->entryWithNote($page, 'pomyłka')->selectLink('Edytuj wpis')->link()->getUri();

        $this->deleteEntry('pomyłka');

        $this->client->request('GET', $editUrl);
        $this->assertBatchNotFoundPage();
        $this->client->request('POST', $editUrl, ['entry_edit' => ['note' => 'poprawka']]);
        $this->assertBatchNotFoundPage();
    }
}
