<?php

namespace App\Tests;

final class DeleteBatchTest extends AppWebTestCase
{
    public function testDeletedBatchDisappearsFromList(): void
    {
        $this->addBatch('Mistake');
        $this->addBatch('Linden mead');

        $this->deleteBatch('Mistake');

        self::assertResponseRedirects('/', 303);
        $list = $this->client->followRedirect();
        self::assertSame(['Linden mead'], array_column($this->batchRows($list), 0));
    }

    public function testDeleteIsOfferedOnlyAtTheBottomOfEditPage(): void
    {
        $this->addBatch('Mistake');
        $page = $this->openBatch('Mistake');

        self::assertCount(0, $page->filter('main form[action$="/delete"]'), 'The batch page has no delete buttons.');
        self::assertCount(0, $page->selectButton('Delete batch'));

        $edit = $this->client->clickLink('Edit batch');

        self::assertCount(1, $edit->selectButton('Delete batch'));
        $forms = $edit->filter('main form');
        self::assertStringEndsWith('/delete', (string) $forms->last()->attr('action'), 'Deleting is at the end of the edit page.');
    }

    public function testDeleteButtonAsksForConfirmation(): void
    {
        $this->addBatch('Mistake');
        $crawler = $this->openBatchEdit('Mistake');

        $form = $crawler->selectButton('Delete batch')->form();

        self::assertSame('post', strtolower($form->getMethod()));
        $formNode = $form->getFormNode();
        self::assertStringContainsString('confirm', $formNode->getAttribute('data-controller'));
        self::assertNotSame('', $formNode->getAttribute('data-confirm-message-value'));
    }

    public function testDeletedBatchPageEditAndEntriesShowBatchNotFoundPage(): void
    {
        $this->addBatch('Mistake');
        $this->openBatch('Mistake');
        $this->addEntry('Entry before the deletion');
        $batchUrl = $this->client->getRequest()->getUri();
        $deleteForm = $this->openBatchEdit('Mistake')->selectButton('Delete batch')->form();

        $this->client->submit($deleteForm);

        $this->client->request('GET', $batchUrl);
        $this->assertBatchNotFoundPage();

        $this->client->request('GET', $batchUrl.'/edit');
        $this->assertBatchNotFoundPage();

        $this->client->request('POST', $batchUrl.'/entries', ['entry' => ['note' => 'After the deletion']]);
        $this->assertBatchNotFoundPage();

        $this->client->submit($deleteForm);
        $this->assertBatchNotFoundPage();
    }

    public function testDeleteWithoutValidCsrfTokenIsRejected(): void
    {
        $this->addBatch('Linden mead');

        $this->deleteBatch('Linden mead', ['_csrf_token' => 'bad-token']);

        self::assertResponseStatusCodeSame(403);
        $list = $this->client->request('GET', '/');
        self::assertSame(['Linden mead'], array_column($this->batchRows($list), 0));
    }

    public function testDeleteRequestWithoutTokenIsRejected(): void
    {
        $this->addBatch('Linden mead');
        $this->openBatch('Linden mead');
        $batchUrl = $this->client->getRequest()->getUri();

        $this->client->request('POST', $batchUrl.'/delete');

        self::assertResponseStatusCodeSame(403);
        $list = $this->client->request('GET', '/');
        self::assertSame(['Linden mead'], array_column($this->batchRows($list), 0));
    }
}
