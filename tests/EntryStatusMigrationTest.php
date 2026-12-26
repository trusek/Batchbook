<?php

namespace App\Tests;

/**
 * Entries from before statuses (#92) get one from their date: up to and including today (the day in Poland at the time
 * of the migration) done, later ones planned, so that after the deployment plans and the journal look the same as before.
 *
 * An exception to HTTP-only tests: an entry without a status cannot be added through the application, so the state before
 * and after is set and read with SQL (dbal:run-sql), and the migration command reverts and repeats the migration.
 */
final class EntryStatusMigrationTest extends AppWebTestCase
{
    private const MIGRATION = 'DoctrineMigrations\Version20261221130000';

    public function testEntriesUpToTodayAreDoneAndLaterArePlannedIncludingDeletedOnes(): void
    {
        // Already 16 March in Poland, still 15 in UTC: a migration counting the day in UTC would take today's entry for a plan.
        $this->setNow('2026-03-16 00:30');
        $this->addBatch('Chokeberry wine');
        $this->openBatch('Chokeberry wine');
        $this->addEntry('yesterday', '2026-03-15');
        $this->addEntry('today', '2026-03-16');
        $this->addEntry('tomorrow', '2026-03-17');
        $this->addEntry('deleted plan', '2026-03-18');
        $this->deleteEntry('deleted plan');
        $this->migrate('--down');

        $this->migrate('--up');

        self::assertSame(
            ['deleted plan=planned', 'today=done', 'tomorrow=planned', 'yesterday=done'],
            $this->sqlColumn("SELECT note || '=' || status AS v FROM entry ORDER BY note"),
        );
    }

    private function migrate(string $direction): void
    {
        $result = $this->console(['command' => 'doctrine:migrations:execute', 'versions' => [self::MIGRATION], $direction => true, '--no-interaction' => true]);
        self::assertSame(0, $result['exitCode'], $result['output'].$result['errorOutput']);
    }

    /**
     * @return list<string>
     */
    private function sqlColumn(string $sql): array
    {
        $result = $this->console(['command' => 'dbal:run-sql', 'sql' => $sql]);
        self::assertSame(0, $result['exitCode'], $result['errorOutput']);
        preg_match_all('/^\s*(\S.*?=\w+)\s*$/mu', $result['output'], $matches);

        return $matches[1];
    }
}
