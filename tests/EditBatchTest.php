<?php

namespace App\Tests;

final class EditBatchTest extends AppWebTestCase
{
    public function testEditingBatchChangesItsDataOnPageAndList(): void
    {
        $this->addBatch('Linden mead', 'wine', '2026-03-10', 'Old description');
        $this->openBatch('Linden mead');

        $this->client->clickLink('Edit batch');
        $this->client->submitForm('Save', [
            'batch[name]' => 'Linden blossom mead',
            'batch[type]' => 'beer',
            'batch[startDate]' => '2026-03-12',
            'batch[description]' => 'New description',
        ]);

        self::assertResponseStatusCodeSame(303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Linden blossom mead');
        self::assertSelectorTextContains('main [data-batch-type]', 'Beer');
        self::assertSelectorTextContains('main [data-batch-start-date]', '12.03.2026');
        self::assertSelectorTextContains('main [data-batch-description]', 'New description');

        $list = $this->client->request('GET', '/');
        self::assertSame([['Linden blossom mead', 'Beer', '12.03.2026']], $this->batchRows($list));
    }

    public function testEditFormIsPrefilledWithCurrentData(): void
    {
        $this->addBatch('Linden mead', 'beer', '2026-03-10', 'A description');
        $this->openBatch('Linden mead');

        $crawler = $this->client->clickLink('Edit batch');

        $values = $crawler->selectButton('Save')->form()->getValues();
        self::assertSame('Linden mead', $values['batch[name]']);
        self::assertSame('beer', $values['batch[type]']);
        self::assertSame('2026-03-10', $values['batch[startDate]']);
        self::assertSame('A description', $values['batch[description]']);
    }

    public function testEditRejectsBlankNameAndKeepsOldData(): void
    {
        $this->addBatch('Linden mead');
        $this->openBatch('Linden mead');

        $this->client->clickLink('Edit batch');
        $this->client->submitForm('Save', ['batch[name]' => '   ']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main form', 'Enter the batch name.');

        $list = $this->client->request('GET', '/');
        self::assertSame('Linden mead', $this->batchRows($list)[0][0]);
    }

    public function testRejectedEditShowsTypedValuesOnlyInFormFields(): void
    {
        $this->addBatch('Linden mead', 'wine', '2026-03-10', 'Old description');
        $this->openBatchEdit('Linden mead');

        $page = $this->client->submitForm('Save', [
            'batch[name]' => '',
            'batch[type]' => 'beer',
            'batch[startDate]' => '2026-03-12',
            'batch[description]' => 'New description',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Edit: Linden mead', $page->filter('title')->text());
        self::assertSame([['Linden mead', 'Wine', '10.03.2026']], $this->batchRows($page));
        self::assertCount(1, $page->filter('[data-confirm-message-value=\'Delete the batch "Linden mead" together with its entries?\']'));

        $values = $page->selectButton('Save')->form()->getValues();
        self::assertSame('', $values['batch[name]']);
        self::assertSame('beer', $values['batch[type]']);
        self::assertSame('2026-03-12', $values['batch[startDate]']);
        self::assertSame('New description', $values['batch[description]']);
    }

    public function testEditingDeletedBatchShowsBatchNotFoundPage(): void
    {
        $this->addBatch('Mistake');
        $this->openBatchEdit('Mistake');
        $editUrl = $this->client->getRequest()->getUri();

        $this->deleteBatch('Mistake');

        $this->client->request('GET', $editUrl);
        $this->assertBatchNotFoundPage();
        $this->client->request('POST', $editUrl, ['batch' => ['name' => 'After the deletion']]);
        $this->assertBatchNotFoundPage();
    }
}
