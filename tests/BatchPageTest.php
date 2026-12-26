<?php

namespace App\Tests;

final class BatchPageTest extends AppWebTestCase
{
    public function testBatchOnListLeadsToPageWithItsDetails(): void
    {
        $this->addBatch('Linden mead', 'wine', '2026-03-10', "Linden honey 3 kg\nWater 6 l");
        $this->addBatch('Another batch', 'beer');

        $this->openBatch('Linden mead');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Linden mead');
        self::assertSelectorTextContains('main [data-batch-type]', 'Wine');
        self::assertSelectorTextContains('main [data-batch-start-date]', '10.03.2026');
        $description = $this->client->getCrawler()->filter('[data-batch-description]')->html();
        self::assertMatchesRegularExpression('#Linden honey 3 kg<br\s*/?>\s*Water 6 l#', $description);
        self::assertSelectorTextNotContains('main', 'Another batch');
    }

    public function testUnknownBatchShowsBatchNotFoundPage(): void
    {
        $this->client->request('GET', '/batches/999');

        $this->assertBatchNotFoundPage();
        self::assertSelectorExists('main a[href="/"]');
    }
}
