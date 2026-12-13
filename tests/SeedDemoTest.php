<?php

namespace App\Tests;

use Symfony\Component\DomCrawler\Crawler;

/**
 * Dane demo: polecenie app:seed-demo wypełnia pustą bazę nastawami z wpisami przeszłymi i przyszłymi
 * względem zegara, żeby aplikację dało się obejrzeć bez ręcznego wpisywania (README: „Dane demo”).
 */
final class SeedDemoTest extends AppWebTestCase
{
    public function testDashboardShowsPlansAndActivityAfterSeeding(): void
    {
        $result = $this->console(['command' => 'app:seed-demo']);

        self::assertSame(0, $result['exitCode'], $result['errorOutput']);
        $dashboard = $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertGreaterThan(0, $this->feedEntries($dashboard, 'Najbliższe plany'));
        self::assertGreaterThan(0, $this->feedEntries($dashboard, 'Ostatnia aktywność'));
    }

    public function testSeedsThirtyBatchesOneWithLongJournalAndHidesDeletedOnes(): void
    {
        $this->console(['command' => 'app:seed-demo']);

        $dashboard = $this->client->request('GET', '/');
        self::assertCount(30, $this->sidebar($dashboard));
        self::assertStringNotContainsString('USUNIĘTY', $dashboard->html());
        self::assertGreaterThanOrEqual(50, \count($this->journal($this->openBatch('Miód pitny z czarną porzeczką'))));
        self::assertStringNotContainsString('USUNIĘTY', $this->openBatch('Nastaw z usuniętymi wpisami')->html());
    }

    public function testRefusesWhenDatabaseIsNotEmptyAndLeavesItUntouched(): void
    {
        $this->addBatch('Mój nastaw');
        $this->openBatch('Mój nastaw');
        $this->addEntry('mój wpis', '2026-03-10T10:00');

        $result = $this->console(['command' => 'app:seed-demo']);

        self::assertSame(1, $result['exitCode']);
        self::assertStringContainsString('Baza nie jest pusta', $result['errorOutput']);
        self::assertSame(['Mój nastaw'], array_keys($this->sidebar($this->client->request('GET', '/'))));
    }

    public function testRefusesEvenWhenTheOnlyBatchIsDeleted(): void
    {
        $this->addBatch('Usunięty');
        $this->deleteBatch('Usunięty');

        $result = $this->console(['command' => 'app:seed-demo']);

        self::assertSame(1, $result['exitCode']);
    }

    public function testForceReplacesExistingData(): void
    {
        $this->addBatch('Mój nastaw');

        $result = $this->console(['command' => 'app:seed-demo', '--force' => true]);

        self::assertSame(0, $result['exitCode'], $result['errorOutput']);
        $sidebar = $this->sidebar($this->client->request('GET', '/'));
        self::assertArrayNotHasKey('Mój nastaw', $sidebar);
        self::assertArrayHasKey('Wino truskawkowe', $sidebar);
    }

    private function feedEntries(Crawler $dashboard, string $heading): int
    {
        return $dashboard->filter('main section')
            ->reduce(static fn (Crawler $s): bool => trim($s->filter('h2')->text()) === $heading)
            ->filter('[data-feed-entry]')
            ->count();
    }
}
