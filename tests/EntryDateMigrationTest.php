<?php

namespace App\Tests;

/**
 * Entries from before #73 have a time; the migration keeps their date (Europe/Warsaw wall-clock time) and cuts off the time.
 *
 * An exception to HTTP-only tests: an entry with a time can no longer be added through the application, and after the
 * migration the time is not visible anywhere, so the state before and after is set and read with SQL (dbal:run-sql).
 */
final class EntryDateMigrationTest extends AppWebTestCase
{
    private const MIGRATION = 'DoctrineMigrations\Version20261221120000';

    public function testKeepsDateOfExistingEntriesAndDropsTime(): void
    {
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('late evening', '2026-03-14');
        $this->addEntry('early morning', '2026-03-10');
        $this->sql("UPDATE entry SET occurred_at = '2026-03-14 23:59:00' WHERE note = 'late evening'");
        $this->sql("UPDATE entry SET occurred_at = '2026-03-10 00:01:00' WHERE note = 'early morning'");
        // The test database already has all migrations; without this, execute refuses to record the version a second time.
        $this->sql(sprintf("DELETE FROM doctrine_migration_versions WHERE version = '%s'", self::MIGRATION));

        $result = $this->console(['command' => 'doctrine:migrations:execute', 'versions' => [self::MIGRATION], '--up' => true, '--no-interaction' => true]);

        self::assertSame(0, $result['exitCode'], $result['output'].$result['errorOutput']);
        $stored = $this->sql("SELECT note || '=' || occurred_at AS v FROM entry ORDER BY occurred_at");
        self::assertStringContainsString('early morning=2026-03-10 00:00:00', $stored);
        self::assertStringContainsString('late evening=2026-03-14 00:00:00', $stored);
        self::assertSame([['14.03.2026', 'late evening'], ['10.03.2026', 'early morning']], $this->journal($this->openBatch('Chokeberry wine')));
    }

    private function sql(string $sql): string
    {
        $result = $this->console(['command' => 'dbal:run-sql', 'sql' => $sql]);
        self::assertSame(0, $result['exitCode'], $result['errorOutput']);

        return $result['output'];
    }
}
