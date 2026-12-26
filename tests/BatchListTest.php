<?php

namespace App\Tests;

final class BatchListTest extends AppWebTestCase
{
    public function testEmptyListShowsMessageAndLinkToAddBatch(): void
    {
        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'There are no batches yet');
        self::assertCount(1, $crawler->selectLink('Add a batch'));
    }

    public function testLayoutIsEnglishAndMobileFriendly(): void
    {
        $crawler = $this->client->request('GET', '/');

        self::assertSame('en', $crawler->filter('html')->attr('lang'));
        self::assertSelectorExists('meta[name="viewport"][content*="width=device-width"]');
    }
}
