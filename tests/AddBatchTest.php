<?php

namespace App\Tests;

use Symfony\Component\DomCrawler\Crawler;

final class AddBatchTest extends AppWebTestCase
{
    public function testNewBatchWithTodayStartDateAppearsOnList(): void
    {
        $crawler = $this->client->request('GET', '/');
        $this->client->click($crawler->selectLink('Add a batch')->link());
        self::assertResponseIsSuccessful();

        $this->client->submitForm('Save', [
            'batch[name]' => 'Chokeberry wine',
            'batch[type]' => 'wine',
            'batch[startDate]' => '2026-03-15',
        ]);

        self::assertResponseRedirects('/');
        $crawler = $this->client->followRedirect();

        self::assertSame([
            ['Chokeberry wine', 'Wine', '15.03.2026'],
        ], $this->batchRows($crawler));
    }

    public function testBatchWithoutStartDateCanBeAdded(): void
    {
        $this->addBatch('Beer without a date', 'beer', '');

        self::assertSame([
            ['Beer without a date', 'Beer', ''],
        ], $this->batchRows($this->client->followRedirect()));
    }

    public function testBlankNameIsRejectedWithErrorAtField(): void
    {
        $this->addBatch('   ', 'wine', '2026-03-15');

        self::assertResponseStatusCodeSame(422);
        $nameRow = $this->client->getCrawler()->filter('#batch_name')->ancestors()->first();
        self::assertStringContainsString('Enter the batch name.', $nameRow->text());

        $this->client->request('GET', '/');
        self::assertSelectorTextContains('main', 'There are no batches yet');
    }

    public function testTwoBatchesCanHaveTheSameName(): void
    {
        $this->addBatch('Chokeberry wine', 'wine', '2025-09-01');
        $this->addBatch('Chokeberry wine', 'wine', '2026-03-15');

        self::assertSame([
            ['Chokeberry wine', 'Wine', '15.03.2026'],
            ['Chokeberry wine', 'Wine', '01.09.2025'],
        ], $this->batchRows($this->client->followRedirect()));
    }

    public function testListIsSortedNewestFirstByStartDateOrCreationDate(): void
    {
        $this->setNow('2026-03-01 10:00');
        $this->addBatch('No date, created 1 March', 'beer', '');
        $this->addBatch('Start 10 March (backdated)', 'wine', '2026-03-10');
        $this->setNow('2026-03-20 10:00');
        $this->addBatch('No date, created 20 March', 'wine', '');
        $this->addBatch('Start 5 February', 'wine', '2026-02-05');
        $this->addBatch('Start 15 March', 'beer', '2026-03-15');

        $names = array_column($this->batchRows($this->client->followRedirect()), 0);

        self::assertSame([
            'No date, created 20 March',
            'Start 15 March',
            'Start 10 March (backdated)',
            'No date, created 1 March',
            'Start 5 February',
        ], $names);
    }

    /**
     * The start date counts as the start of the day, so a batch without a date created
     * on the same day is higher. With equal sort dates, the batch created later is higher.
     */
    public function testStartDateCountsAsStartOfDayAgainstCreationTimeOfUndatedBatch(): void
    {
        $this->setNow('2026-03-15 00:00');
        $this->addBatch('No date, created 15 March at midnight', 'wine', '');
        $this->setNow('2026-03-15 08:00');
        $this->addBatch('No date, created 15 March in the morning', 'wine', '');
        $this->setNow('2026-03-15 20:00');
        $this->addBatch('Start 15 March, created in the evening', 'beer', '2026-03-15');

        $names = array_column($this->batchRows($this->client->followRedirect()), 0);

        self::assertSame([
            'No date, created 15 March in the morning',
            'Start 15 March, created in the evening',
            'No date, created 15 March at midnight',
        ], $names);
    }

    public function testFormOffersBatchTypesWithReadableLabels(): void
    {
        $crawler = $this->client->request('GET', '/batches/new');

        self::assertSame(
            ['Wine', 'Beer'],
            $crawler->filter('select[name="batch[type]"] option')->each(static fn (Crawler $o): string => $o->text()),
        );
    }
}
