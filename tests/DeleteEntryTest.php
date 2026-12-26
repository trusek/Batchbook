<?php

namespace App\Tests;

use Symfony\Component\DomCrawler\Form;

final class DeleteEntryTest extends AppWebTestCase
{
    use EntryEditing;

    /**
     * Scenario 5 (Correction): when I edit or delete an entry, the journal updates and the deleted entry disappears.
     */
    public function testEditingAndDeletingEntriesUpdatesJournal(): void
    {
        $this->addBatch('Chokeberry wine', 'wine', '2026-03-01');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('started', '2026-03-01');
        $this->addEntry('mistake', '2026-03-10');
        $this->addEntry('added sugar', '2026-03-14');

        $this->editEntry('added sugar', ['entry_edit[occurredAt]' => '2026-03-05']);
        $this->deleteEntry('mistake');

        self::assertResponseRedirects(null, 303);
        self::assertSame([
            ['05.03.2026', 'added sugar'],
            ['01.03.2026', 'started'],
        ], $this->journal($this->client->followRedirect()));
    }

    public function testDeleteIsOfferedOnlyInEntryEditNextToSaveAndCancel(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $page = $this->addEntry('mistake');

        self::assertCount(0, $page->filter('main form[action$="/delete"]'), 'A journal row has no delete button.');

        $edit = $this->openEntryEdit('mistake');
        $frameId = $this->entryWithNote($page, 'mistake')->closest('turbo-frame')?->attr('id');
        $frame = $edit->filter(sprintf('turbo-frame[id="%s"]', $frameId));

        self::assertCount(1, $frame->selectButton('Delete entry'));
        self::assertCount(1, $frame->selectButton('Save'));
        self::assertCount(1, $frame->selectLink('Cancel'));
    }

    public function testDeleteButtonAsksForConfirmationAndRefreshesJournal(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $page = $this->addEntry('mistake');

        $form = $this->entryDeleteForm('mistake');

        self::assertSame('post', strtolower($form->getMethod()));
        $formNode = $form->getFormNode();
        self::assertStringContainsString('confirm', $formNode->getAttribute('data-controller'));
        self::assertNotSame('', $formNode->getAttribute('data-confirm-message-value'));
        self::assertCount(1, $page->filter(sprintf('turbo-frame[id="%s"] [data-entry]', $formNode->getAttribute('data-turbo-frame'))));
    }

    public function testDeletedEntryDoesNotCountTowardLastEntryDate(): void
    {
        $this->addBatch('Chokeberry wine', 'wine', '2026-03-01');
        $this->addBatch('Linden mead', 'wine', '2026-02-01');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('started', '2026-03-01');
        $this->addEntry('mistake', '2026-03-14');
        $this->openBatch('Linden mead');
        $this->addEntry('only entry, a mistake', '2026-03-02');

        $this->deleteEntry('only entry, a mistake');
        $this->openBatch('Chokeberry wine');
        $this->deleteEntry('mistake');

        $list = $this->client->request('GET', '/');
        self::assertSame(['Chokeberry wine' => '01.03.2026', 'Linden mead' => ''], $this->lastEntryDates($list));
    }

    public function testDeleteWithoutValidCsrfTokenIsRejected(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('important entry');

        $this->deleteEntry('important entry', ['_csrf_token' => 'bad-token']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['important entry'], array_column($this->journal($this->openBatch('Chokeberry wine')), 1));
    }

    public function testDeleteRequestWithoutTokenIsRejected(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('important entry');
        $deleteUrl = $this->entryDeleteForm('important entry')->getUri();

        $this->client->request('POST', $deleteUrl);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['important entry'], array_column($this->journal($this->openBatch('Chokeberry wine')), 1));
    }

    public function testEditingOrDeletingDeletedEntryShowsBatchNotFoundPage(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $page = $this->addEntry('mistake');
        $editUrl = $this->entryWithNote($page, 'mistake')->selectLink('Edit entry')->link()->getUri();
        $deleteForm = $this->entryDeleteForm('mistake');

        $this->client->submit($deleteForm);

        $this->client->request('GET', $editUrl);
        $this->assertBatchNotFoundPage();
        $this->client->request('POST', $editUrl, ['entry_edit' => ['note' => 'correction']]);
        $this->assertBatchNotFoundPage();
        $this->client->submit($deleteForm);
        $this->assertBatchNotFoundPage();
    }

    public function testDeletingEntryOfDeletedBatchShowsBatchNotFoundPage(): void
    {
        $this->addBatch('Mistake');
        $this->openBatch('Mistake');
        $this->addEntry('entry');
        $deleteForm = $this->entryDeleteForm('entry');

        $this->deleteBatch('Mistake');

        $this->client->submit($deleteForm);
        $this->assertBatchNotFoundPage();
    }

    private function entryDeleteForm(string $note): Form
    {
        return $this->openEntryEdit($note)->selectButton('Delete entry')->form();
    }
}
