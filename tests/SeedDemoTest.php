<?php

namespace App\Tests;

/**
 * Demo data: the app:seed-demo command fills an empty database with batches that have done entries and Plans
 * relative to the clock, so that the application can be viewed without typing data in by hand (README: "Demo data").
 */
final class SeedDemoTest extends AppWebTestCase
{
    use DashboardSections;

    public function testDashboardShowsPlansAndActivityAfterSeeding(): void
    {
        $result = $this->console(['command' => 'app:seed-demo']);

        self::assertSame(0, $result['exitCode'], $result['errorOutput']);
        $dashboard = $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertNotEmpty($this->feedNotes($dashboard, 'Upcoming plans'));
        self::assertNotEmpty($this->feedNotes($dashboard, 'Recent activity'));
    }

    public function testSeedsThirtyBatchesOneWithLongJournalAndHidesDeletedOnes(): void
    {
        $this->console(['command' => 'app:seed-demo']);

        $dashboard = $this->client->request('GET', '/');
        self::assertCount(30, $this->sidebar($dashboard));
        self::assertStringNotContainsString('DELETED', $dashboard->html());
        self::assertGreaterThanOrEqual(50, \count($this->journal($this->openBatch('Blackcurrant mead'))));
        self::assertStringNotContainsString('DELETED', $this->openBatch('Batch with deleted entries')->html());
    }

    public function testRefusesWhenDatabaseIsNotEmptyAndLeavesItUntouched(): void
    {
        $this->addBatch('My batch');
        $this->openBatch('My batch');
        $this->addEntry('my entry', '2026-03-10');

        $result = $this->console(['command' => 'app:seed-demo']);

        self::assertSame(1, $result['exitCode']);
        self::assertStringContainsString('The database is not empty', $result['errorOutput']);
        self::assertSame(['My batch'], array_keys($this->sidebar($this->client->request('GET', '/'))));
    }

    public function testRefusesEvenWhenTheOnlyBatchIsDeleted(): void
    {
        $this->addBatch('Deleted');
        $this->deleteBatch('Deleted');

        $result = $this->console(['command' => 'app:seed-demo']);

        self::assertSame(1, $result['exitCode']);
    }

    public function testForceReplacesExistingData(): void
    {
        $this->addBatch('My batch');

        $result = $this->console(['command' => 'app:seed-demo', '--force' => true]);

        self::assertSame(0, $result['exitCode'], $result['errorOutput']);
        $sidebar = $this->sidebar($this->client->request('GET', '/'));
        self::assertArrayNotHasKey('My batch', $sidebar);
        self::assertArrayHasKey('Strawberry wine', $sidebar);
    }
}
